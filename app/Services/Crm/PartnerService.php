<?php

namespace App\Services\Crm;

use App\Models\LostSale;
use App\Models\Partner;
use App\Models\PartnerOffer;
use App\Models\PartnerRfq;
use App\Models\SalesOrderLine;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Messaging\MessageSender;
use App\Services\Numbering\DocumentNumber;
use App\Services\Parties\PartyService;
use App\Services\Purchasing\PurchaseOrderService;
use App\Services\Workflow\Flow;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * M023 partner network: approved dealers/traders/workshops used when branch stock cannot serve a customer.
 *  RFQ (from a backordered order line, a lost sale or by hand) → invite active sourcing partners (WhatsApp/SMS optional)
 *  → record offers → compare landed cost, ETA, authenticity, warranty → award (human decision, separate permission)
 *  → draft LPO to the partner's supplier record for the normal LPO approval.
 */
class PartnerService
{
    public function __construct(private PartyService $parties) {}

    public function create(array $partyData, array $data, User $by, ?string $partyId = null, bool $confirmed = false): Partner
    {
        return DB::transaction(function () use ($partyData, $data, $by, $partyId, $confirmed) {
            $party = $partyId ? \App\Models\Party::findOrFail($partyId) : $this->parties->create(['kind' => 'organization'] + $partyData, $by, ['partner'], $confirmed);
            $this->parties->addRole($party, 'partner');
            if (Partner::where('party_id', $party->id)->exists()) {
                throw ValidationException::withMessages(['party_id' => "{$party->display_name} is already a partner."]);
            }

            return Partner::create($this->fields($data) + ['party_id' => $party->id, 'code' => DocumentNumber::code('PTN', 4), 'status' => 'prospect', 'created_by' => $by->id]);
        });
    }

    public function update(Partner $partner, array $partyData, array $data): void
    {
        DB::transaction(function () use ($partner, $partyData, $data) {
            if ($partyData) {
                $this->parties->update($partner->party, $partyData + $partner->party->only(PartyService::FIELDS));
            }
            $partner->fill($this->fields($data))->save();
        });
    }

    public function setStatus(Partner $partner, string $status, ?string $note, User $by): void
    {
        if ($status === 'active' && $partner->hasCapability('sourcing') && ! $partner->supplier_id) {
            throw ValidationException::withMessages(['status' => 'Link the partner to an approved supplier record first — awarded RFQs become LPOs to that supplier.']);
        }
        $partner->forceFill(['status' => $status, 'notes' => trim(($partner->notes ? $partner->notes . "\n" : '') . now()->format('d M Y') . " {$status}: {$note}")])->save();
        Flow::event('partner.' . $status, $partner, ['note' => $note, 'by' => $by->id]);
    }

    /* ---------------- RFQs ---------------- */

    public function openRfq(array $data, User $by): PartnerRfq
    {
        $line = filled($data['sales_order_line_id'] ?? null) ? SalesOrderLine::with(['product', 'order'])->find($data['sales_order_line_id']) : null;
        $lost = filled($data['lost_sale_id'] ?? null) ? LostSale::with('product')->find($data['lost_sale_id']) : null;
        $product = $line?->product ?? $lost?->product ?? (filled($data['product_id'] ?? null) ? \App\Models\Product::find($data['product_id']) : null);

        $rfq = PartnerRfq::create([
            'number' => DocumentNumber::next('RFQ'), 'product_id' => $product?->id,
            'part_number' => $data['part_number'] ?? $product?->oem_number ?? $lost?->part_number,
            'description' => $data['description'] ?? $product?->name ?? $lost?->description ?? 'Part request',
            'quantity' => (float) ($data['quantity'] ?? ($line ? $line->backordered() : ($lost ? (float) $lost->quantity : 1))),
            'needed_by' => $data['needed_by'] ?? $line?->order?->required_date, 'branch_id' => $data['branch_id'] ?? $line?->order?->branch_id ?? $lost?->branch_id,
            'sales_order_line_id' => $line?->id, 'lost_sale_id' => $lost?->id, 'status' => 'open',
            'closes_at' => now()->addDays((int) config('crm.partners.rfq_days', 2)), 'invited' => [], 'created_by' => $by->id,
        ]);
        Flow::event('partner_rfq.opened', $rfq, ['product_id' => $rfq->product_id]);

        return $rfq;
    }

    /** Invite partners; optionally message them (SMS / WhatsApp). Returns [invited, messaged, failed]. */
    public function invite(PartnerRfq $rfq, array $partnerIds, ?string $channel, User $by): array
    {
        $this->assertOpen($rfq);
        $partners = Partner::with('party')->whereIn('id', $partnerIds)->where('status', 'active')->get();
        $rfq->forceFill(['invited' => array_values(array_unique([...($rfq->invited ?? []), ...$partners->pluck('id')->all()]))])->save();
        $sent = $failed = 0;
        if ($channel) {
            $text = "Polparts RFQ {$rfq->number}: please quote " . rtrim(rtrim(number_format((float) $rfq->quantity, 4), '0'), '.') . " x {$rfq->description}"
                . ($rfq->part_number ? " (part no. {$rfq->part_number})" : '') . ($rfq->needed_by ? ', needed by ' . $rfq->needed_by->format('d M') : '')
                . '. Reply with price, quantity available, lead time and whether genuine.';
            foreach ($partners as $p) {
                $phone = $p->party->phone ?? $p->party->contacts()->whereNotNull('phone')->value('phone');
                if (! $phone) {
                    $failed++;
                    continue;
                }
                try {
                    $channel === 'whatsapp' ? app(MessageSender::class)->whatsappText($phone, $text, $rfq, $by) : app(MessageSender::class)->sms($phone, $text, $rfq, $by);
                    $sent++;
                } catch (Throwable $e) {
                    report($e);
                    $failed++;
                }
            }
        }

        return [$partners->count(), $sent, $failed];
    }

    public function recordOffer(PartnerRfq $rfq, array $data, User $by): PartnerOffer
    {
        $this->assertOpen($rfq);

        return PartnerOffer::updateOrCreate(['rfq_id' => $rfq->id, 'partner_id' => $data['partner_id']], [
            'unit_price' => $data['unit_price'], 'freight' => $data['freight'] ?? 0, 'quantity_available' => $data['quantity_available'],
            'lead_days' => $data['lead_days'] ?? 0, 'genuineness' => $data['genuineness'], 'warranty_months' => $data['warranty_months'] ?? 0,
            'valid_until' => $data['valid_until'] ?? null, 'received_via' => $data['received_via'] ?? 'phone', 'notes' => $data['notes'] ?? null,
            'status' => 'received', 'recorded_by' => $by->id,
        ]);
    }

    /** Pick the offer and raise a draft LPO to the partner's supplier record (approved through the normal LPO flow). */
    public function award(PartnerRfq $rfq, PartnerOffer $offer, Warehouse $warehouse, User $by, ?string $note = null): \App\Models\PurchaseOrder
    {
        $this->assertOpen($rfq);
        $partner = $offer->partner;
        if (! $partner->supplier || ! $partner->supplier->canTransact()) {
            throw ValidationException::withMessages(['offer' => "{$partner->party->display_name} has no approved supplier record — onboard it under Suppliers first."]);
        }
        if (! $rfq->product_id) {
            throw ValidationException::withMessages(['offer' => 'Link the RFQ to a product (create it in the catalogue if it is new) before awarding.']);
        }

        return DB::transaction(function () use ($rfq, $offer, $warehouse, $by, $note, $partner) {
            $orders = app(PurchaseOrderService::class);
            $header = ['supplier_id' => $partner->supplier_id, 'warehouse_id' => $warehouse->id, 'currency' => 'KES', 'order_date' => today()->toDateString(),
                       'expected_date' => today()->addDays((int) $offer->lead_days)->toDateString(), 'supplier_reference' => $rfq->number,
                       'notes' => "Partner RFQ {$rfq->number}" . ($note ? " — {$note}" : '')];
            $po = $orders->create($header, $by);
            $orders->update($po, $header, [[
                'product_id' => $rfq->product_id, 'quantity' => min((float) $rfq->quantity, (float) $offer->quantity_available),
                'unit_price' => $offer->landedCost(), 'description' => config("crm.partners.genuineness.{$offer->genuineness}") . ($offer->warranty_months ? ", {$offer->warranty_months} months warranty" : ''),
            ]], $by);

            PartnerOffer::where('rfq_id', $rfq->id)->whereKeyNot($offer->id)->update(['status' => 'declined']);
            $offer->forceFill(['status' => 'selected'])->save();
            $rfq->forceFill(['status' => 'awarded', 'awarded_offer_id' => $offer->id, 'purchase_order_id' => $po->id])->save();
            audit('updated', "{$rfq->number} awarded to {$partner->party->display_name} → {$po->number}", $rfq, [], [], ['offer_id' => $offer->id, 'purchase_order_id' => $po->id]);
            Flow::event('partner_rfq.awarded', $rfq, ['partner_id' => $partner->id, 'purchase_order_id' => $po->id]);

            return $po;
        });
    }

    public function cancel(PartnerRfq $rfq, string $reason): void
    {
        $this->assertOpen($rfq);
        $rfq->forceFill(['status' => 'cancelled', 'cancel_reason' => $reason])->save();
    }

    /** Scorecard over 12 months: invitations, response rate, wins, quoted vs actual lead time. */
    public function scorecard(Partner $partner): array
    {
        $since = now()->subYear();
        $invited = PartnerRfq::where('created_at', '>=', $since)->get()->filter(fn ($r) => in_array($partner->id, $r->invited ?? [], true))->count();
        $offers = PartnerOffer::where('partner_id', $partner->id)->where('created_at', '>=', $since)->get();
        $won = $offers->where('status', 'selected');
        $actual = $won->map(function ($o) {
            $po = $o->rfq?->purchaseOrder;
            $grn = $po ? $po->receipts()->where('status', 'posted')->min('document_date') : null;

            return $grn ? $po->order_date->diffInDays(\Illuminate\Support\Carbon::parse($grn)) : null;
        })->filter(fn ($v) => $v !== null);

        return [
            'invited' => $invited, 'offers' => $offers->count(), 'response_rate' => $invited ? round($offers->count() / $invited * 100) : null,
            'won' => $won->count(), 'quoted_lead' => $won->avg('lead_days'), 'actual_lead' => $actual->isNotEmpty() ? round($actual->avg(), 1) : null,
            'genuine_share' => $offers->count() ? round($offers->where('genuineness', 'genuine')->count() / $offers->count() * 100) : null,
        ];
    }

    private function fields(array $d): array
    {
        return array_intersect_key($d, array_flip(['type', 'capabilities', 'regions', 'supplier_id', 'agreement_ref', 'agreement_start', 'agreement_end', 'terms', 'notes']));
    }

    private function assertOpen(PartnerRfq $rfq): void
    {
        if ($rfq->status !== 'open') {
            throw ValidationException::withMessages(['rfq' => "{$rfq->number} is {$rfq->status}."]);
        }
    }
}
