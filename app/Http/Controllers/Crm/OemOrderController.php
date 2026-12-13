<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\OemOrder;
use App\Models\OemOrderLine;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\Crm\OemOrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** M022 Isuzu East Africa orders and back-order tracking. */
class OemOrderController extends Controller
{
    public function __construct(private OemOrderService $oem) {}

    public function index(Request $request): View
    {
        $tab = $request->query('tab') === 'backorders' ? 'backorders' : 'orders';

        return view('oem.index', [
            'tab'    => $tab,
            'orders' => OemOrder::with(['purchaseOrder.supplier', 'purchaseOrder.warehouse'])->withCount('lines')->latest()->limit(300)->get(),
            'lines'  => $tab === 'backorders' ? OemOrderLine::with(['order.purchaseOrder', 'poLine.product', 'salesOrderLine.order.customer'])
                ->whereHas('order', fn ($q) => $q->whereNotIn('status', ['closed', 'cancelled']))
                ->where(fn ($q) => $q->where('backorder_qty', '>', 0)->orWhereIn('oem_status', ['pending', 'confirmed', 'backordered', 'partially_shipped']))
                ->get()->sortBy(fn ($l) => $l->eta?->timestamp ?? PHP_INT_MAX) : collect(),
            'stats'  => [
                'open'       => OemOrder::whereNotIn('status', ['closed', 'cancelled'])->count(),
                'backorders' => OemOrderLine::where('oem_status', 'backordered')->whereHas('order', fn ($q) => $q->whereNotIn('status', ['closed', 'cancelled']))->count(),
                'overdue'    => OemOrderLine::whereNotNull('eta')->where('eta', '<', today())->whereNotIn('oem_status', ['shipped', 'cancelled'])->whereHas('order', fn ($q) => $q->whereNotIn('status', ['closed', 'cancelled']))->count(),
                'customers'  => OemOrderLine::whereNotNull('sales_order_line_id')->whereNotIn('oem_status', ['shipped', 'cancelled'])->whereHas('order', fn ($q) => $q->whereNotIn('status', ['closed', 'cancelled']))->count(),
            ],
        ]);
    }

    public function create(Request $request): View
    {
        $warehouses = Warehouse::where('is_active', true)->orderBy('code')->get();
        $warehouse = $warehouses->firstWhere('id', $request->query('warehouse_id')) ?? $warehouses->first();

        return view('oem.create', [
            'warehouses'   => $warehouses->mapWithKeys(fn ($w) => [$w->id => "{$w->code} — {$w->name}"]),
            'warehouse'    => $warehouse,
            'distributors' => $this->oem->distributors(),
            'rows'         => $warehouse ? $this->oem->suggestion($warehouse) : collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'supplier_id'  => ['required', Rule::exists('suppliers', 'id')->where('status', 'approved')],
            'warehouse_id' => ['required', Rule::exists('warehouses', 'id')],
            'order_type'   => ['required', Rule::in(array_keys(config('crm.oem.order_types')))],
            'notes'        => ['nullable', 'string', 'max:1000'],
            'lines'        => ['required', 'array'],
            'lines.*.pick' => ['nullable', 'boolean'],
            'lines.*.product_id' => ['required', Rule::exists('products', 'id')],
            'lines.*.quantity'   => ['nullable', 'numeric', 'min:0'],
            'lines.*.sales_order_line_id' => ['nullable', Rule::exists('sales_order_lines', 'id')],
        ]);
        $lines = array_values(array_filter($data['lines'], fn ($l) => ! empty($l['pick'])));
        $oem = $this->oem->create(Supplier::findOrFail($data['supplier_id']), Warehouse::findOrFail($data['warehouse_id']), $data['order_type'], $lines, $request->user(), $data['notes'] ?? null);

        return redirect()->route('purchase-orders.show', $oem->purchase_order_id)->with('status', "Distributor order drafted as {$oem->purchaseOrder->number}. Check prices, then submit the LPO for approval; record the distributor's order number under Isuzu EA orders once placed.");
    }

    public function show(OemOrder $oem): View
    {
        return view('oem.show', ['oem' => $oem->load(['purchaseOrder.supplier', 'purchaseOrder.warehouse', 'lines.poLine.product', 'lines.salesOrderLine.order.customer', 'creator'])]);
    }

    public function submit(Request $request, OemOrder $oem): RedirectResponse
    {
        $this->oem->submit($oem, $request->validate(['oem_reference' => ['required', 'string', 'max:60']])['oem_reference'], $request->user());

        return redirect()->route('oem.show', $oem)->with('status', 'Marked as placed with the distributor.');
    }

    public function update(Request $request, OemOrder $oem): RedirectResponse
    {
        $data = $request->validate([
            'oem_reference' => ['nullable', 'string', 'max:60'], 'acknowledgement_no' => ['nullable', 'string', 'max:60'],
            'shipment_ref' => ['nullable', 'string', 'max:120'], 'eta' => ['nullable', 'date'],
            'lines' => ['nullable', 'array'],
            'lines.*.confirmed_qty' => ['nullable', 'numeric', 'min:0'], 'lines.*.backorder_qty' => ['nullable', 'numeric', 'min:0'],
            'lines.*.shipped_qty' => ['nullable', 'numeric', 'min:0'], 'lines.*.cancelled_qty' => ['nullable', 'numeric', 'min:0'],
            'lines.*.eta' => ['nullable', 'date'], 'lines.*.superseded_by' => ['nullable', 'string', 'max:60'], 'lines.*.notes' => ['nullable', 'string', 'max:255'],
        ]);
        $this->oem->applyUpdate($oem, $data, $data['lines'] ?? [], $request->user());

        return redirect()->route('oem.show', $oem)->with('status', 'Distributor update saved.');
    }

    public function import(Request $request): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:10240']]);
        $r = $this->oem->importReport($request->file('file'), $request->user());
        $msg = "{$r['updated']} line(s) updated from the distributor report.";

        return redirect()->route('oem.index', ['tab' => 'backorders'])->with('status', $msg)
            ->withErrors($r['unmatched'] ? ['file' => array_merge(['Not matched to an open order line:'], array_slice($r['unmatched'], 0, 30))] : []);
    }

    public function close(Request $request, OemOrder $oem): RedirectResponse
    {
        $status = $request->validate(['status' => ['required', Rule::in(['closed', 'cancelled'])]])['status'];
        $this->oem->close($oem, $status, $request->user());

        return redirect()->route('oem.show', $oem)->with('status', 'Order ' . $status . '.');
    }
}
