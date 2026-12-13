<?php

namespace App\Services\Stock;

use App\Models\Product;
use App\Models\StockHold;
use App\Models\User;
use App\Services\Files\EvidenceService;
use App\Services\Numbering\DocumentNumber;
use App\Services\Workflow\Flow;
use App\Support\SystemUser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * FR-12 stock hold / quarantine.
 *  place   — available → quarantine on the ledger (state_change, value unchanged); owner, reason, review date required.
 *  request — the owner/placer asks to release it to available, move it to damaged, or write it off.
 *  approve — someone else (stock.hold_release, not the requester) approves; the ledger move is posted then.
 * Held stock is never sellable (only "available" is). Holds past their review date escalate daily.
 */
class StockHoldService
{
    public function __construct(private StockLedger $ledger) {}

    public function place(array $d, User $by, ?UploadedFile $evidence = null): StockHold
    {
        $product = Product::findOrFail($d['product_id']);
        $qty = round((float) $d['quantity'], 4);
        if ($qty <= 0) {
            throw ValidationException::withMessages(['quantity' => 'Enter a quantity above zero.']);
        }
        if (! array_key_exists($d['reason'], StockHold::REASONS)) {
            throw ValidationException::withMessages(['reason' => 'Choose a reason.']);
        }
        $review = Carbon::parse($d['review_by']);
        if ($review->lt(today()) || $review->gt(today()->addDays(90))) {
            throw ValidationException::withMessages(['review_by' => 'Review within the next 90 days.']);
        }

        return DB::transaction(function () use ($d, $by, $evidence, $product, $qty, $review) {
            $hold = StockHold::create([
                'number' => DocumentNumber::next('HLD'), 'product_id' => $product->id, 'warehouse_id' => $d['warehouse_id'],
                'bin_id' => $d['bin_id'] ?? null, 'lot' => filled($d['lot'] ?? null) ? $d['lot'] : null, 'quantity' => $qty,
                'reason' => $d['reason'], 'note' => $d['note'] ?? null, 'status' => 'held', 'review_by' => $review->toDateString(),
                'owner_id' => $d['owner_id'] ?? $by->id, 'placed_by' => $by->id, 'placed_at' => now(),
            ]);
            if ($evidence) {
                $hold->forceFill(['evidence_file_id' => app(EvidenceService::class)->store($evidence, 'stock_hold', $hold, $by)->id])->save();
            }
            $this->move($hold, 'available', 'quarantine', 'place', $by);
            audit('stock_hold.placed', "{$hold->number}: " . Qty::show($qty) . " × {$product->sku} on hold — " . StockHold::REASONS[$hold->reason], $hold, [], [],
                ['product_id' => $product->id, 'review_by' => $hold->review_by->toDateString(), 'owner_id' => $hold->owner_id]);
            if ($hold->owner_id !== $by->id) {
                Flow::notify($hold->owner_id, "Stock hold {$hold->number} assigned to you", "{$product->sku} × " . Qty::show($qty) . ' — review by ' . $hold->review_by->format('d M Y'), route('stock-holds.index'));
            }

            return $hold;
        });
    }

    public function requestRelease(StockHold $hold, string $to, string $note, User $by): void
    {
        if ($hold->status !== 'held') {
            throw ValidationException::withMessages(['hold' => "{$hold->number} is " . strtolower(StockHold::STATUSES[$hold->status][0]) . '.']);
        }
        if (! array_key_exists($to, StockHold::RELEASE_TO)) {
            throw ValidationException::withMessages(['release_to' => 'Choose where the stock goes.']);
        }
        $hold->forceFill(['status' => 'release_requested', 'release_to' => $to, 'release_note' => mb_substr($note, 0, 500),
                          'release_requested_by' => $by->id, 'release_requested_at' => now()])->save();
        Flow::task(['type' => 'stock_hold_release', 'unique' => true, 'priority' => $to === 'write_off' ? 'high' : 'normal',
            'title' => "Approve {$hold->number}: " . StockHold::RELEASE_TO[$to], 'body' => "{$hold->product->sku} × " . Qty::show($hold->quantity) . " — {$note}",
            'subject' => $hold, 'url' => route('stock-holds.index'), 'assignee_permission' => 'stock.hold_release', 'branch_id' => $hold->warehouse?->branch_id], $by);
        audit('stock_hold.release_requested', "{$hold->number}: release requested — " . StockHold::RELEASE_TO[$to], $hold, [], ['release_to' => $to], ['note' => $note]);
    }

    /** Maker-checker: the approver is never the person who asked for the release (nor, for write-off, who placed it). */
    public function approve(StockHold $hold, bool $approve, ?string $note, User $by): void
    {
        if ($hold->status !== 'release_requested') {
            throw ValidationException::withMessages(['hold' => "{$hold->number} has no release request."]);
        }
        if (! $by->is_platform_admin && ($hold->release_requested_by === $by->id || ($hold->release_to === 'write_off' && $hold->placed_by === $by->id))) {
            throw ValidationException::withMessages(['hold' => 'Someone other than the requester must approve this release (maker-checker).']);
        }
        DB::transaction(function () use ($hold, $approve, $note, $by) {
            if (! $approve) {
                $hold->forceFill(['status' => 'held', 'release_note' => trim(($hold->release_note ?? '') . "\nRejected by {$by->name}: " . ($note ?? ''))])->save();
                Flow::done($hold, 'stock_hold_release', 'done', $by, 'Rejected');
                audit('stock_hold.release_rejected', "{$hold->number}: release rejected" . ($note ? " — {$note}" : ''), $hold);

                return;
            }
            match ($hold->release_to) {
                'available' => $this->move($hold, 'quarantine', 'available', 'release', $by),
                'damaged'   => $this->move($hold, 'quarantine', 'damaged', 'release', $by),
                'write_off' => $this->ledger->post($this->header($hold, 'write_off', $by), [[
                    'move_type' => 'adjustment_out', 'product_id' => $hold->product_id, 'warehouse_id' => $hold->warehouse_id, 'bin_id' => $hold->bin_id,
                    'lot' => $hold->lot, 'state' => 'quarantine', 'quantity' => Qty::neg(Qty::fmt($hold->quantity)), 'valuation' => 'out',
                    'notes' => "Hold {$hold->number} written off: {$hold->release_note}"]]),
            };
            $hold->forceFill(['status' => $hold->release_to === 'write_off' ? 'written_off' : 'released', 'released_by' => $by->id, 'released_at' => now()])->save();
            Flow::done($hold, null, 'done', $by, 'Approved');
            audit('stock_hold.' . ($hold->status === 'written_off' ? 'written_off' : 'released'), "{$hold->number}: " . StockHold::RELEASE_TO[$hold->release_to]
                . ' approved by ' . $by->name, $hold, ['status' => 'release_requested'], ['status' => $hold->status], ['note' => $note]);
        });
    }

    /** Scheduled (controls:housekeeping holds): holds past their review date → urgent task to the owner, once a day. */
    public function escalateOverdue(): int
    {
        $n = 0;
        StockHold::with('product')->whereIn('status', ['held', 'release_requested'])->whereDate('review_by', '<', today())->get()
            ->each(function (StockHold $h) use (&$n) {
                Flow::task(['type' => 'stock_hold_review', 'unique' => true, 'priority' => 'urgent',
                    'title' => "Overdue stock hold {$h->number}: {$h->product->sku} × " . Qty::show($h->quantity),
                    'body' => StockHold::REASONS[$h->reason] . ' · review was due ' . $h->review_by->format('d M Y'), 'subject' => $h,
                    'url' => route('stock-holds.index'), 'assignee_id' => $h->owner_id, 'assignee_permission' => $h->owner_id ? null : 'stock.hold_release',
                    'due_hours' => 8], SystemUser::get());
                $n++;
            });

        return $n;
    }

    private function move(StockHold $hold, string $from, string $to, string $phase, User $by): void
    {
        $base = ['product_id' => $hold->product_id, 'warehouse_id' => $hold->warehouse_id, 'bin_id' => $hold->bin_id, 'lot' => $hold->lot,
                 'notes' => "Hold {$hold->number}", 'move_type' => 'state_change', 'valuation' => 'neutral'];
        $q = Qty::fmt($hold->quantity);
        $this->ledger->post($this->header($hold, $phase, $by), [$base + ['state' => $from, 'quantity' => Qty::neg($q)], $base + ['state' => $to, 'quantity' => $q]]);
    }

    private function header(StockHold $hold, string $phase, User $by): array
    {
        return ['key' => "stock_hold:{$hold->id}:{$phase}", 'type' => 'hold:' . $phase, 'source_type' => 'stock_hold', 'source_id' => $hold->id,
                'reference' => $hold->number, 'occurred_on' => today()->toDateString(), 'user_id' => $by->id];
    }
}
