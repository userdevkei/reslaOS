<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\Party;
use App\Models\Partner;
use App\Models\PartnerOffer;
use App\Models\PartnerRfq;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\Crm\PartnerService;
use App\Services\Parties\PartyMatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** M023 partner network: partners, RFQs, offers, award. */
class PartnerController extends Controller
{
    public function __construct(private PartnerService $partners) {}

    public function index(): View
    {
        return view('partners.index', [
            'partners' => Partner::with(['party', 'supplier'])->withCount(['offers', 'offers as won_count' => fn ($q) => $q->where('status', 'selected')])->orderBy('code')->get(),
            'rfqs'     => PartnerRfq::with(['product:id,sku,name'])->withCount('offers')->orderByRaw("status = 'open' DESC")->latest()->limit(200)->get(),
        ]);
    }

    public function create(Request $request, PartyMatcher $matcher): View
    {
        $old = $request->old();

        return view('partners.create', ['partner' => new Partner(['type' => 'dealer', 'capabilities' => ['sourcing']]), 'party' => new Party(['country' => 'Kenya']),
            'candidates' => filled($old['display_name'] ?? null) ? $matcher->candidates($old) : collect()] + $this->options());
    }

    public function store(Request $request): RedirectResponse
    {
        [$party, $data] = $this->validated($request);
        $extra = $request->validate(['party_id' => ['nullable', Rule::exists('parties', 'id')], 'confirm_new' => ['nullable', 'boolean']]);
        $p = $this->partners->create($party, $data, $request->user(), $extra['party_id'] ?? null, $request->boolean('confirm_new'));

        return redirect()->route('partners.show', $p)->with('status', "Partner {$p->code} added as a prospect. Link its supplier record, then activate it.");
    }

    public function show(Partner $partner): View
    {
        return view('partners.show', ['partner' => $partner->load(['party.contacts', 'supplier']), 'party' => $partner->party, 'score' => $this->partners->scorecard($partner),
            'offers' => $partner->offers()->with('rfq')->latest()->limit(50)->get()] + $this->options());
    }

    public function update(Request $request, Partner $partner): RedirectResponse
    {
        [$party, $data] = $this->validated($request);
        $this->partners->update($partner, $party, $data);

        return redirect()->route('partners.show', $partner)->with('status', 'Partner saved.');
    }

    public function status(Request $request, Partner $partner): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(Partner::STATUSES))], 'note' => ['required', 'string', 'max:255']]);
        $this->partners->setStatus($partner, $data['status'], $data['note'], $request->user());

        return back()->with('status', "Partner is now {$data['status']}.");
    }

    /* ---------------- RFQs ---------------- */

    public function rfqCreate(Request $request): View
    {
        return view('partners.rfq-create', [
            'line'     => $request->query('sales_order_line') ? \App\Models\SalesOrderLine::with(['product', 'order'])->find($request->query('sales_order_line')) : null,
            'lost'     => $request->query('lost_sale') ? \App\Models\LostSale::with('product')->find($request->query('lost_sale')) : null,
            'product'  => $request->query('product') ? \App\Models\Product::find($request->query('product')) : null,
            'branches' => \App\Models\Branch::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function rfqStore(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['nullable', Rule::exists('products', 'id')], 'part_number' => ['nullable', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:255', 'required_without:product_id'], 'quantity' => ['required', 'numeric', 'gt:0'],
            'needed_by' => ['nullable', 'date', 'after_or_equal:today'], 'branch_id' => ['nullable', Rule::exists('branches', 'id')],
            'sales_order_line_id' => ['nullable', Rule::exists('sales_order_lines', 'id')], 'lost_sale_id' => ['nullable', Rule::exists('lost_sales', 'id')],
        ]);
        $rfq = $this->partners->openRfq($data, $request->user());

        return redirect()->route('partners.rfqs.show', $rfq)->with('status', "{$rfq->number} opened — invite partners.");
    }

    public function rfqShow(PartnerRfq $rfq): View
    {
        $rfq->load(['product', 'offers.partner.party', 'purchaseOrder', 'salesOrderLine.order.customer', 'creator']);
        $invited = Partner::with('party')->whereIn('id', $rfq->invited ?? [])->get();
        $best = $rfq->offers->where('status', '!=', 'declined')->sortBy(fn ($o) => $o->landedCost())->first();

        return view('partners.rfq', [
            'rfq' => $rfq, 'invited' => $invited, 'best' => $best,
            'candidates' => Partner::with('party')->where('status', 'active')->get()->filter(fn ($p) => $p->hasCapability('sourcing'))->sortBy(fn ($p) => $p->party->display_name),
            'warehouses' => Warehouse::where('is_active', true)->orderBy('code')->get()->mapWithKeys(fn ($w) => [$w->id => "{$w->code} — {$w->name}"]),
        ]);
    }

    public function rfqInvite(Request $request, PartnerRfq $rfq): RedirectResponse
    {
        $data = $request->validate(['partners' => ['required', 'array', 'min:1'], 'partners.*' => [Rule::exists('partners', 'id')], 'channel' => ['nullable', Rule::in(['sms', 'whatsapp'])]]);
        [$n, $sent, $failed] = $this->partners->invite($rfq, $data['partners'], $data['channel'] ?? null, $request->user());

        return back()->with('status', "{$n} partner(s) invited" . ($data['channel'] ?? null ? ", {$sent} messaged" . ($failed ? ", {$failed} could not be messaged" : '') : '') . '.');
    }

    public function rfqOffer(Request $request, PartnerRfq $rfq): RedirectResponse
    {
        $data = $request->validate([
            'partner_id' => ['required', Rule::exists('partners', 'id')], 'unit_price' => ['required', 'numeric', 'gt:0'], 'freight' => ['nullable', 'numeric', 'min:0'],
            'quantity_available' => ['required', 'numeric', 'gt:0'], 'lead_days' => ['required', 'integer', 'min:0', 'max:365'],
            'genuineness' => ['required', Rule::in(array_keys(config('crm.partners.genuineness')))], 'warranty_months' => ['nullable', 'integer', 'min:0', 'max:60'],
            'valid_until' => ['nullable', 'date'], 'received_via' => ['nullable', Rule::in(['phone', 'whatsapp', 'sms', 'email', 'visit'])], 'notes' => ['nullable', 'string', 'max:255'],
        ]);
        $this->partners->recordOffer($rfq, $data, $request->user());

        return back()->with('status', 'Offer recorded.');
    }

    public function rfqAward(Request $request, PartnerRfq $rfq): RedirectResponse
    {
        $data = $request->validate(['offer_id' => ['required', Rule::exists('partner_offers', 'id')->where('rfq_id', $rfq->id)], 'warehouse_id' => ['required', Rule::exists('warehouses', 'id')],
            'note' => ['nullable', 'string', 'max:255']]);
        $po = $this->partners->award($rfq, PartnerOffer::findOrFail($data['offer_id']), Warehouse::findOrFail($data['warehouse_id']), $request->user(), $data['note'] ?? null);

        return redirect()->route('purchase-orders.show', $po)->with('status', "{$rfq->number} awarded — {$po->number} drafted. Submit it for approval.");
    }

    public function rfqCancel(Request $request, PartnerRfq $rfq): RedirectResponse
    {
        $this->partners->cancel($rfq, $request->validate(['reason' => ['required', 'string', 'max:255']])['reason']);

        return back()->with('status', "{$rfq->number} cancelled.");
    }

    private function options(): array
    {
        return ['types' => config('crm.partners.types'), 'capabilities' => config('crm.partners.capabilities'),
                'suppliers' => Supplier::orderBy('name')->get()->mapWithKeys(fn ($s) => [$s->id => "{$s->name} ({$s->code}) — " . strtolower($s->statusLabel())])];
    }

    private function validated(Request $request): array
    {
        $party = $request->validate([
            'display_name' => ['required', 'string', 'max:190'], 'legal_name' => ['nullable', 'string', 'max:190'],
            'kra_pin' => ['nullable', 'regex:/^[A-Za-z][0-9]{9}[A-Za-z]$/'], 'phone' => ['nullable', 'regex:/^\+?[0-9 ]{7,20}$/'],
            'email' => ['nullable', 'email', 'max:150'], 'address' => ['nullable', 'string', 'max:255'], 'city' => ['nullable', 'string', 'max:80'],
        ], [], ['display_name' => 'name']);
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(config('crm.partners.types')))], 'capabilities' => ['nullable', 'array'],
            'capabilities.*' => [Rule::in(array_keys(config('crm.partners.capabilities')))], 'regions' => ['nullable', 'string', 'max:190'],
            'supplier_id' => ['nullable', Rule::exists('suppliers', 'id')], 'agreement_ref' => ['nullable', 'string', 'max:60'],
            'agreement_start' => ['nullable', 'date'], 'agreement_end' => ['nullable', 'date', 'after_or_equal:agreement_start'],
            'terms' => ['nullable', 'string', 'max:500'], 'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $data['capabilities'] = array_values($data['capabilities'] ?? []);

        return [$party, $data];
    }
}
