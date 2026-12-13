<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\TaxClass;
use App\Models\Warehouse;
use App\Services\Files\EvidenceService;
use App\Services\Sales\QuotationService;
use App\Services\Workflow\WorkflowEngine;
use App\Support\DataTable;
use App\Support\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** M007 quotations: pricing from M013, approval of discounts, frozen sent versions, line-level partial acceptance. */
class QuotationController extends Controller
{
    public function __construct(private QuotationService $quotes) {}

    public function index(): View
    {
        return view('quotations.index', [
            'states'   => config('workflows.definitions.quotation.states'),
            'awaiting' => Quotation::where('status', 'pending_approval')->count(),
        ]);
    }

    /** J03: lines still awaiting the customer's decision, by validity. */
    public function openLines(Request $request): View
    {
        return view('quotations.open-lines', ['lines' => $this->quotes->openLines($request->input('branch_id'))]);
    }

    public function data(Request $request): JsonResponse
    {
        $query = Quotation::query()->with(['customer:id,code,name', 'branch:id,code'])->withCount('lines');
        $status = $request->input('status', 'open');
        match ($status) {
            'open'  => $query->whereIn('status', ['draft', 'pending_approval', 'approved', 'sent', 'partially_accepted']),
            'all'   => $query->where('status', '!=', 'superseded'),
            default => $query->where('status', $status),
        };
        if ($request->boolean('mine')) {
            $query->where('created_by', $request->user()->id);
        }
        if (filled($c = $request->input('customer_id'))) {
            $query->where('customer_id', $c);
        }

        return DataTable::respond($request, $query, [
            'number'   => ['search' => ['number', 'customer_reference'], 'order' => 'number'],
            'customer' => ['search' => fn (Builder $w, string $like) => $w->orWhereHas('customer', fn ($q) => $q->where('name', 'like', $like)->orWhere('code', 'like', $like))],
            'date'     => ['order' => 'quote_date'],
            'valid'    => ['order' => 'valid_until'],
            'total'    => ['order' => 'total'],
            'status'   => ['order' => 'status'],
        ], fn (Quotation $q) => [
            'number'   => '<a href="' . route('quotations.show', $q) . '" class="sku-link">' . e($q->reference()) . '</a>' . ($q->customer_reference ? '<div class="muted small">Ref ' . e($q->customer_reference) . '</div>' : ''),
            'customer' => e($q->customer?->name) . '<div class="muted small">' . e($q->customer?->code) . ' · ' . e($q->branch?->code) . '</div>',
            'date'     => e($q->quote_date->format('d M Y')),
            'valid'    => '<span class="' . ($q->valid_until->isPast() && in_array($q->status, ['approved', 'sent'], true) ? 'text-danger' : '') . '">' . e($q->valid_until->format('d M Y')) . '</span>',
            'total'    => 'KES ' . number_format((float) $q->total, 2) . '<div class="muted small">' . e($q->lines_count) . ' line(s)' . ((float) $q->discount_total > 0 ? ' · disc. ' . number_format((float) $q->discount_total, 0) : '') . '</div>',
            'status'   => $q->statusBadge(),
            'actions'  => '<div class="actions"><a href="' . route('quotations.show', $q) . '" class="btn btn-secondary btn-sm">Open</a>'
                . '<a href="' . route('quotations.print', $q) . '" target="_blank" rel="noopener" class="btn btn-ghost btn-sm">PDF</a></div>',
        ], fn (Builder $q) => $q->orderByDesc('quote_date')->orderByDesc('number')->orderByDesc('version'));
    }

    public function create(Request $request): View
    {
        $customer = $request->query('customer') ? Customer::find($request->query('customer')) : null;
        $warehouse = Warehouse::where('is_active', true)->when($customer?->branch_id, fn ($q, $b) => $q->orderByRaw('branch_id = ? DESC', [$b]))->orderBy('code')->first();

        return view('quotations.create', [
            'quote'      => new Quotation(['customer_id' => $customer?->id, 'lead_id' => $request->query('lead'), 'warehouse_id' => $warehouse?->id, 'valid_until' => today()->addDays((int) config('sales.quotation.validity_days', 14))]),
            'customer'   => $customer,
            'vehicles'   => $customer ? $customer->vehicles()->where('is_active', true)->with('vehicleModel.make')->get()->mapWithKeys(fn ($v) => [$v->id => $v->label()]) : [],
        ] + $this->options());
    }

    public function store(Request $request): RedirectResponse
    {
        $q = $this->quotes->create($this->headerRules($request), $request->user());

        return redirect()->route('quotations.show', $q)->with('status', "{$q->number} created. Add the parts.");
    }

    public function show(Quotation $quotation, WorkflowEngine $engine): View
    {
        $quotation->load(['customer.party', 'vehicle.vehicleModel.make', 'branch', 'warehouse', 'priceList', 'creator', 'sender',
            'lines.product.baseUnit', 'lines.taxClass', 'lines.acceptance', 'lines.orderLine.order', 'acceptances.order', 'acceptances.evidence', 'acceptances.recorder']);
        $user = request()->user();

        return view('quotations.show', $this->options() + [
            'quote'          => $quotation,
            'canEdit'        => $quotation->isEditable() && Gate::allows('quotations.create'),
            'canAccept'      => $quotation->isOpenForAcceptance() && Gate::allows('quotations.accept'),
            'canRevise'      => Gate::allows('quotations.create') && $engine->blocker($quotation, 'quotation', 'revise', $user) === null
                                && ! Quotation::where('number', $quotation->number)->where('version', '>', $quotation->version)->exists(),
            'approvalReason' => $quotation->isEditable() ? $this->quotes->approvalReason($quotation, $user) : null,
            'versions'       => $quotation->versions()->get(['id', 'number', 'version', 'status', 'total', 'created_at']),
            'showCost'       => Gate::allows('pricing.view_cost'),
            'vehicles'       => $quotation->customer->vehicles()->where('is_active', true)->with('vehicleModel.make')->get()->mapWithKeys(fn ($v) => [$v->id => $v->label()]),
        ]);
    }

    public function update(Request $request, Quotation $quotation, WorkflowEngine $engine): RedirectResponse
    {
        $header = $this->headerRules($request, $quotation);
        $lines  = $request->validate([
            'lines'                    => ['nullable', 'array', 'max:300'],
            'lines.*.product_id'       => ['nullable', 'string', 'size:12'],
            'lines.*.description'      => ['nullable', 'string', 'max:255'],
            'lines.*.quantity'         => ['required_with:lines.*.product_id', 'nullable', 'numeric', 'gt:0', 'max:9999999'],
            'lines.*.unit_price'       => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'lines.*.discount_percent' => ['nullable', 'numeric', 'between:0,100'],
            'lines.*.tax_class_id'     => ['nullable', Rule::exists('tax_classes', 'id')],
            'lines.*.lead_time'        => ['nullable', 'string', 'max:60'],
            'lines.*.valid_until'      => ['nullable', 'date', 'after_or_equal:today'],
            'lines.*.alternative_of'   => ['nullable', 'integer', 'min:1'],
        ], [], ['lines.*.quantity' => 'quantity', 'lines.*.unit_price' => 'unit price'])['lines'] ?? [];
        $lines = array_values(array_filter($lines, fn ($l) => filled($l['product_id'] ?? null)));

        $this->quotes->update($quotation, $header, $lines, $request->user());

        if ($then = $request->input('then')) {
            $quotation->refresh();
            $transition = $engine->blocker($quotation, 'quotation', 'finalise', $request->user()) === null ? 'finalise' : 'submit';
            $engine->apply($quotation, 'quotation', $transition, $request->user());
            $msg = $quotation->refresh()->status === 'approved' ? 'Saved and ready to send.' : 'Saved and sent for price approval.';

            return redirect()->route('quotations.show', $quotation)->with('status', $msg);
        }

        return redirect()->route('quotations.show', $quotation)->with('status', 'Draft saved.');
    }

    public function revise(Request $request, Quotation $quotation): RedirectResponse
    {
        $note = $request->validate(['note' => ['nullable', 'string', 'max:255']])['note'] ?? null;
        $new  = $this->quotes->revise($quotation, $request->user(), $note);

        return redirect()->route('quotations.show', $new)->with('status', "Version {$new->version} created — edit and send it. Version {$quotation->version} is kept.");
    }

    public function accept(Request $request, Quotation $quotation): RedirectResponse
    {
        $data = $request->validate([
            'decisions'          => ['required', 'array'],
            'decisions.*'        => [Rule::in(['accepted', 'deferred', 'rejected', 'pending'])],
            'accepted_by_name'   => ['required', 'string', 'max:120'],
            'channel'            => ['required', Rule::in(array_keys(config('sales.quotation.acceptance_channels')))],
            'reference'          => ['nullable', 'string', 'max:120'],
            'accepted_at'        => ['nullable', 'date', 'before_or_equal:now'],
            'notes'              => ['nullable', 'string', 'max:500'],
            'evidence'           => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,eml,msg', 'max:10240'],
            'warehouse_id'       => ['required', Rule::exists('warehouses', 'id')->where('is_active', true)],
            'required_date'      => ['nullable', 'date', 'after_or_equal:today'],
            'customer_reference' => ['nullable', 'string', 'max:60'],
            'delivery_address'   => ['nullable', 'string', 'max:255'],
            'confirm'            => ['nullable', 'boolean'],
            'quantities'         => ['nullable', 'array'],
            'quantities.*'       => ['nullable', 'numeric', 'gt:0'],
            'idempotency_key'    => ['nullable', 'string', 'max:64'],
        ]);

        $acceptance = $this->quotes->accept($quotation, $data['decisions'],
            array_intersect_key($data, array_flip(['accepted_by_name', 'channel', 'reference', 'accepted_at', 'notes', 'quantities', 'idempotency_key'])),
            $request->file('evidence'),
            array_intersect_key($data, array_flip(['warehouse_id', 'required_date', 'customer_reference', 'delivery_address'])) + ['confirm' => $request->boolean('confirm')],
            $request->user());
        $order = $acceptance->order;

        return redirect()->route('orders.show', $order)->with('status', "Acceptance recorded — {$order->number} created ("
            . strtolower(strip_tags($order->statusBadge())) . ').');
    }

    public function evidence(Request $request, Quotation $quotation, string $acceptance, EvidenceService $evidence): BinaryFileResponse
    {
        $a = $quotation->acceptances()->whereKey($acceptance)->with('evidence')->firstOrFail();
        abort_unless($a->evidence, 404);

        return $evidence->response($request, $a->evidence);
    }

    public function print(Quotation $quotation): Response
    {
        $quotation->load(['customer.party', 'vehicle.vehicleModel.make', 'branch', 'warehouse', 'lines.product.baseUnit', 'creator']);
        $final = ! in_array($quotation->status, ['draft', 'pending_approval'], true);

        return Pdf::stream('quotations.pdf', ['quote' => $quotation, 'final' => $final], str_replace('/', '-', $quotation->reference()) . '.pdf', [
            'title'     => 'Quotation ' . $quotation->reference(),
            'watermark' => $final ? (in_array($quotation->status, ['expired', 'cancelled', 'superseded', 'declined'], true) ? strtoupper(strip_tags($quotation->statusBadge())) : null) : 'DRAFT',
        ]);
    }

    /** Price + stock for one product (line editor). */
    public function lookup(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product_id'   => ['required', 'string', 'size:12'],
            'customer_id'  => ['nullable', 'string', 'size:12'],
            'warehouse_id' => ['required', 'string', 'size:12'],
            'quantity'     => ['nullable', 'numeric', 'gt:0'],
        ]);
        $product   = Product::with(['taxClass', 'baseUnit'])->findOrFail($data['product_id']);
        $warehouse = Warehouse::findOrFail($data['warehouse_id']);
        $result    = $this->quotes->lookup($product, isset($data['customer_id']) ? Customer::find($data['customer_id']) : null,
            $warehouse->branch_id, $warehouse->id, (float) ($data['quantity'] ?? 1));
        if (! Gate::allows('pricing.view_cost')) {
            unset($result['cost']);
        }

        return response()->json($result);
    }

    /* ------------------------------------------------------------------ */

    private function options(): array
    {
        return [
            'warehouses' => Warehouse::where('is_active', true)->with('branch:id,code')->orderBy('code')->get()
                ->mapWithKeys(fn ($w) => [$w->id => "{$w->code} — {$w->name}" . ($w->branch ? " ({$w->branch->code})" : '')]),
            'taxClasses' => TaxClass::where('is_active', true)->orderBy('code')->get(),
            'channels'   => config('sales.quotation.acceptance_channels'),
        ];
    }

    private function headerRules(Request $request, ?Quotation $quote = null): array
    {
        return $request->validate([
            'customer_id'        => [$quote ? 'nullable' : 'required', Rule::exists('customers', 'id')->whereNot('status', 'blocked')],
            'lead_id'            => ['nullable', Rule::exists('leads', 'id')],
            'vehicle_id'         => ['nullable', Rule::exists('customer_vehicles', 'id')->where('customer_id', $request->input('customer_id', $quote?->customer_id))],
            'warehouse_id'       => ['required', Rule::exists('warehouses', 'id')->where('is_active', true)],
            'valid_until'        => ['required', 'date', 'after_or_equal:today', 'before:' . today()->addYear()->toDateString()],
            'customer_reference' => ['nullable', 'string', 'max:60'],
            'contact_name'       => ['nullable', 'string', 'max:120'],
            'terms'              => ['nullable', 'string', 'max:2000'],
            'notes'              => ['nullable', 'string', 'max:2000'],
            'internal_notes'     => ['nullable', 'string', 'max:2000'],
        ], ['customer_id.exists' => 'Choose an active customer.']);
    }
}
