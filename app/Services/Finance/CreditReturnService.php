<?php

namespace App\Services\Finance;

use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\StockMove;
use App\Models\StockPosting;
use App\Models\User;
use App\Services\Stock\Qty;
use App\Services\Stock\StockLedger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Goods returned on a credit note go back into stock (move type return_in).
 * They go back to where they were sold from — same warehouse, bin and batch/serial — at the cost they left at,
 * so the average cost and the cost of sales reverse exactly. Condition decides the state: available,
 * quarantine (inspect first) or damaged.
 */
class CreditReturnService
{
    public const STATES = ['available' => 'Back on the shelf (available)', 'quarantine' => 'Quarantine — inspect first', 'damaged' => 'Damaged'];

    public function __construct(private StockLedger $ledger) {}

    /** Original sale moves for an invoice line's product (from the delivery the invoice was raised for). */
    public function saleMoves(Invoice $original, string $productId): Collection
    {
        $dn = $original->delivery?->number;
        if (! $dn) {
            return collect();
        }
        $postings = StockPosting::where('reference', $dn)->pluck('id');

        return StockMove::whereIn('posting_id', $postings)->where('product_id', $productId)->where('move_type', 'sale')->orderBy('seq')->get();
    }

    /** Lines of a credit note that can still go back to stock: [line, credited, returned, left, moves]. */
    public function returnable(Invoice $cn): Collection
    {
        $orig = $cn->original;
        if (! $orig) {
            return collect();
        }

        return $cn->lines->filter(fn ($l) => $l->product_id && $l->product?->product_type !== 'service')->map(function (InvoiceLine $l) use ($orig) {
            $moves = $this->saleMoves($orig, $l->product_id);
            $sold = $moves->sum(fn ($m) => abs((float) $m->quantity));
            $returnedOnOthers = (float) InvoiceLine::whereHas('invoice', fn ($q) => $q->where('original_invoice_id', $orig->id)->where('type', 'credit_note')->where('status', '!=', 'cancelled'))
                ->where('product_id', $l->product_id)->where('id', '!=', $l->id)->sum('returned_quantity');
            $left = max(0, min((float) $l->quantity - (float) $l->returned_quantity, $sold - $returnedOnOthers - (float) $l->returned_quantity));

            return ['line' => $l, 'credited' => (float) $l->quantity, 'returned' => (float) $l->returned_quantity, 'left' => round($left, 4), 'moves' => $moves];
        })->values();
    }

    /**
     * Post goods back to stock.
     *
     * @param array<string, float|string|null> $qty credit-note line id => quantity coming back
     * @return float total quantity returned
     */
    public function post(Invoice $cn, array $qty, string $state, User $by): float
    {
        if (! $cn->isCredit() || ! in_array($cn->status, ['issued', 'paid'], true)) {
            throw ValidationException::withMessages(['return' => 'Goods go back to stock once the credit note is approved.']);
        }
        if (! isset(self::STATES[$state])) {
            throw ValidationException::withMessages(['return_state' => 'Choose the condition of the returned goods.']);
        }
        $cn->loadMissing(['lines.product', 'original.delivery']);
        $rows = $this->returnable($cn)->keyBy(fn ($r) => $r['line']->id);
        $lines = [];
        $done = [];

        foreach ($qty as $lineId => $q) {
            $q = round((float) $q, 4);
            if ($q <= 0) {
                continue;
            }
            $r = $rows[$lineId] ?? throw ValidationException::withMessages(["return.{$lineId}" => 'This line cannot go back to stock (service, or not delivered from stock).']);
            if ($q > $r['left'] + 0.00005) {
                throw ValidationException::withMessages(["return.{$lineId}" => "Line {$r['line']->line_no}: at most " . Qty::show($r['left']) . ' can still go back to stock.']);
            }
            if ($r['moves']->isEmpty()) {
                throw ValidationException::withMessages(["return.{$lineId}" => "Line {$r['line']->line_no}: no stock issue found for the original delivery — receive it with a stock receipt instead."]);
            }
            // Spread over the original issue lines (warehouse, bin, batch/serial), newest first, skipping what earlier returns already put back.
            $alreadyBack = (float) InvoiceLine::whereHas('invoice', fn ($q2) => $q2->where('original_invoice_id', $cn->original_invoice_id)->where('type', 'credit_note'))
                ->where('product_id', $r['line']->product_id)->sum('returned_quantity');
            $left = $q;
            foreach ($r['moves']->reverse() as $m) {
                $cap = abs((float) $m->quantity);
                $skip = min($cap, $alreadyBack);
                $alreadyBack -= $skip;
                $take = round(min($cap - $skip, $left), 4);
                if ($take <= 0) {
                    continue;
                }
                $lines[] = ['move_type' => 'return_in', 'product_id' => $m->product_id, 'warehouse_id' => $m->warehouse_id, 'bin_id' => $m->bin_id,
                    'lot' => $m->lot, 'state' => $state, 'quantity' => Qty::fmt($take), 'valuation' => 'in', 'unit_cost' => $m->unit_cost,
                    'notes' => "Credit note {$cn->number}"];
                $left = round($left - $take, 4);
                if ($left <= 0) {
                    break;
                }
            }
            $done[$lineId] = $q;
        }
        if (! $lines) {
            throw ValidationException::withMessages(['return' => 'Enter a quantity coming back on at least one line.']);
        }

        return DB::transaction(function () use ($cn, $lines, $done, $state, $by) {
            $this->ledger->post(['key' => "credit:{$cn->id}:return:" . md5(json_encode($done) . microtime()), 'type' => 'return_in', 'source_type' => 'invoice',
                'source_id' => $cn->id, 'reference' => $cn->number, 'user_id' => $by->id], $lines);
            foreach ($done as $lineId => $q) {
                InvoiceLine::whereKey($lineId)->update(['returned_quantity' => DB::raw('returned_quantity + ' . (float) $q)]);
            }
            $cn->forceFill(['return_state' => $state])->save();
            audit('invoice.goods_returned', "Goods on {$cn->number} returned to stock (" . self::STATES[$state] . ')', $cn, [], ['lines' => $done, 'state' => $state]);

            return array_sum($done);
        });
    }

    /** On approval: post what was planned when the credit note was drafted. */
    public function postPlanned(Invoice $cn, User $by): float
    {
        $planned = $cn->lines()->where('return_quantity', '>', 0)->get()
            ->mapWithKeys(fn ($l) => [$l->id => max(0, (float) $l->return_quantity - (float) $l->returned_quantity)])->filter()->all();

        return $planned ? $this->post($cn, $planned, $cn->return_state ?: 'available', $by) : 0.0;
    }
}
