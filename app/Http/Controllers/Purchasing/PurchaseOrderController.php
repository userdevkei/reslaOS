<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\TaxClass;
use App\Models\Warehouse;
use App\Services\Purchasing\PurchaseOrderService;
use App\Services\Stock\StockDocumentService;
use App\Support\DataTable;
use App\Support\Pdf;
use Illuminate\Http\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** LPOs. Approval is maker-checker within the approver's limit; stock moves only when goods are received (GRN). */
class PurchaseOrderController extends Controller
{
    public function __construct(private PurchaseOrderService $orders) {}

    public function index(): View
    {
        return view('purchase-orders.index', [
            'suppliers' => Supplier::orderBy('name')->pluck('name', 'id'),
            'awaiting'  => PurchaseOrder::where('status', 'submitted')->count(),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $query = PurchaseOrder::query()->with(['supplier:id,name,code', 'warehouse:id,code,name'])->withCount('lines');

        if (filled($s = $request->input('status'))) {
            $s === 'open' ? $query->whereIn('status', ['draft', 'submitted', 'approved', 'partially_received']) : $query->where('status', $s);
        }
        if (filled($sup = $request->input('supplier'))) {
            $query->where('supplier_id', $sup);
        }

        return DataTable::respond($request, $query, [
            'number'   => ['search' => ['number', 'supplier_reference'], 'order' => 'number'],
            'supplier' => ['search' => fn (Builder $w, string $like) => $w->orWhereHas('supplier', fn ($q) => $q->where('name', 'like', $like)->orWhere('code', 'like', $like))],
            'date'     => ['order' => 'order_date'],
            'expected' => ['order' => 'expected_date'],
            'total'    => ['order' => 'total_base'],
            'status'   => ['order' => 'status'],
        ], fn (PurchaseOrder $po) => [
            'number'   => '<a href="' . route('purchase-orders.show', $po) . '" class="sku-link">' . e($po->number) . '</a>'
                        . ($po->supplier_reference ? '<div class="muted small">Ref ' . e($po->supplier_reference) . '</div>' : ''),
            'supplier' => e($po->supplier?->name) . '<div class="muted small">to ' . e($po->warehouse?->code) . '</div>',
            'date'     => e($po->order_date->format('d M Y')),
            'expected' => $po->expected_date ? e($po->expected_date->format('d M Y')) : '<span class="muted">—</span>',
            'total'    => e($po->currency . ' ' . number_format((float) $po->total, 2)) . ($po->currency !== 'KES' ? '<div class="muted small">KES ' . number_format((float) $po->total_base, 2) . '</div>' : ''),
            'status'   => $po->statusBadge(),
            'actions'  => '<div class="actions">'
                . ($this->orders->canApprove($po, $request->user()) && ($po->status === 'submitted' || $po->lines_count > 0)
                    ? '<form method="POST" action="' . route('purchase-orders.action', [$po, 'approve']) . '" data-confirm="Approve ' . e($po->number) . ' for ' . e($po->currency . ' ' . number_format((float) $po->total, 2)) . '?" data-confirm-button="Approve" data-confirm-tone="primary">'
                      . csrf_field() . '<button type="submit" class="btn btn-primary btn-sm">Approve</button></form>'
                    : '')
                . '<a href="' . route('purchase-orders.show', $po) . '" class="btn btn-secondary btn-sm">Open</a>'
                . '<a href="' . route('purchase-orders.print', $po) . '" target="_blank" rel="noopener" class="btn btn-ghost btn-sm" title="Open PDF">PDF</a>'
                . '</div>',
        ], fn (Builder $q) => $q->orderByDesc('order_date')->orderByDesc('number'));
    }

    public function create(): View
    {
        return view('purchase-orders.create', $this->options() + ['po' => new PurchaseOrder(['order_date' => now(), 'currency' => 'KES', 'exchange_rate' => 1,
            'supplier_id' => Supplier::usable()->whereKey(request('supplier'))->value('id')])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $po = $this->orders->create($this->headerRules($request), $request->user());

        return redirect()->route('purchase-orders.show', $po)->with('status', "{$po->number} created. Add the lines and submit it for approval.");
    }

    public function show(PurchaseOrder $po): View
    {
        $po->load(['supplier', 'warehouse', 'lines.product.baseUnit', 'lines.taxClass', 'creator', 'submitter', 'approver']);

        return view('purchase-orders.show', $this->options() + [
            'po'       => $po,
            'canApproveNow' => $this->orders->canApprove($po, request()->user()),
            'receipts' => $po->receipts()->with('poster')->latest()->get(),
            'canEdit'  => $po->isEditable() && Gate::allows('purchase_orders.create'),
        ]);
    }

    public function update(Request $request, PurchaseOrder $po): RedirectResponse
    {
        $header = $this->headerRules($request);
        $lines  = $request->validate([
            'lines'                    => ['nullable', 'array', 'max:300'],
            'lines.*.product_id'       => ['nullable', 'string', 'size:12'],
            'lines.*.description'      => ['nullable', 'string', 'max:255'],
            'lines.*.quantity'         => ['required_with:lines.*.product_id', 'nullable', 'numeric', 'gt:0', 'max:9999999'],
            'lines.*.unit_price'       => ['required_with:lines.*.product_id', 'nullable', 'numeric', 'min:0', 'max:999999999'],
            'lines.*.discount_percent' => ['nullable', 'numeric', 'between:0,100'],
            'lines.*.tax_class_id'     => ['nullable', Rule::exists('tax_classes', 'id')],
        ], [], ['lines.*.quantity' => 'quantity', 'lines.*.unit_price' => 'unit price'])['lines'] ?? [];

        $lines = array_values(array_filter($lines, fn ($l) => filled($l['product_id'] ?? null)));
        $this->orders->update($po, $header, $lines, $request->user());

        if ($request->input('then') === 'submit') {
            $this->orders->submit($po->refresh(), $request->user());

            return redirect()->route('purchase-orders.show', $po)->with('status', $this->submittedMessage($po->refresh()));
        }

        return redirect()->route('purchase-orders.show', $po)->with('status', 'LPO saved.');
    }

    public function action(Request $request, PurchaseOrder $po, string $action, StockDocumentService $documents): RedirectResponse
    {
        $user = $request->user();

        switch ($action) {
            case 'submit':
                Gate::authorize('purchase_orders.create');
                $this->orders->submit($po, $user);
                return back()->with('status', $this->submittedMessage($po->refresh()));
            case 'approve':
                Gate::authorize('purchase_orders.approve');
                $this->orders->approve($po, $user, $request->input('note') ?? ($user->is_platform_admin ? 'Approved by super admin.' : null));
                return back()->with('status', "{$po->number} approved. It can now be sent to the supplier and received.");
            case 'reject':
                Gate::authorize('purchase_orders.approve');
                $note = $request->validate(['note' => ['required', 'string', 'max:200']], ['note.required' => 'Say why it is returned.'])['note'];
                $this->orders->reject($po, $user, $note);
                return back()->with('status', "{$po->number} returned to draft.");
            case 'cancel':
            case 'close':
                Gate::authorize('purchase_orders.cancel');
                $reason = $request->validate(['reason' => ['required', 'string', 'max:255']], ['reason.required' => 'Give a reason.'])['reason'];
                $action === 'cancel' ? $this->orders->cancel($po, $user, $reason) : $this->orders->close($po, $user, $reason);
                return back()->with('status', "{$po->number} " . ($action === 'cancel' ? 'cancelled.' : 'closed; nothing more will be received.'));
            case 'receive':
                Gate::authorize('stock.receive');
                $grn = $documents->createReceiptFromOrder($po, $user);
                return redirect()->route('stock.documents.show', $grn)->with('status', "{$grn->number} prepared from {$po->number}. Check quantities, bins and lots, then post it.");
        }

        abort(404);
    }

    /** LPO as PDF (mPDF), opened inline in a new tab. */
    public function print(PurchaseOrder $po): Response
    {
        $po->load(['supplier', 'warehouse.branch', 'lines.product.baseUnit', 'lines.taxClass', 'approver', 'creator']);
        $approved = in_array($po->status, ['approved', 'partially_received', 'received', 'closed'], true);

        return Pdf::stream('purchase-orders.pdf', ['po' => $po, 'approved' => $approved], $po->number . '.pdf', [
            'title'     => 'LPO ' . $po->number,
            'watermark' => $approved ? null : strtoupper(PurchaseOrder::STATUSES[$po->status][0] ?? $po->status),
        ]);
    }

    private function submittedMessage(PurchaseOrder $po): string
    {
        return $po->status === 'approved'
            ? "{$po->number} approved (super admin: no second approval needed). It can now be sent and received."
            : "{$po->number} submitted for approval.";
    }

    /* ------------------------------------------------------------------ */

    private function headerRules(Request $request): array
    {
        return $request->validate([
            'supplier_id'        => ['required', Rule::exists('suppliers', 'id')->where('is_active', true)->where('status', 'approved')], // M006: approved suppliers only
            'warehouse_id'       => ['required', Rule::exists('warehouses', 'id')->where('is_active', true)],
            'order_date'         => ['required', 'date'],
            'expected_date'      => ['nullable', 'date', 'after_or_equal:order_date'],
            'currency'           => ['required', 'string', 'size:3'],
            'exchange_rate'      => ['nullable', 'numeric', 'gt:0', 'max:100000'],
            'supplier_reference' => ['nullable', 'string', 'max:60'],
            'notes'              => ['nullable', 'string', 'max:2000'],
            'terms'              => ['nullable', 'string', 'max:1000'],
        ], [], ['supplier_id' => 'supplier', 'warehouse_id' => 'deliver-to warehouse']);
    }

    private function options(): array
    {
        return [
            'suppliers'  => Supplier::usable()->orderBy('name')->get(['id', 'code', 'name', 'currency']),
            'warehouses' => Warehouse::with('branch:id,code,name')->where('is_active', true)->orderBy('code')->get(),
            'taxClasses' => TaxClass::where('is_active', true)->orderByDesc('is_default')->orderBy('code')->get(['id', 'code', 'name', 'rate']),
            'currencies' => config('inventory.currencies', ['KES', 'USD', 'EUR', 'GBP', 'JPY', 'AED', 'INR', 'ZAR']),
        ];
    }
}
