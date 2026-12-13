<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\SalesDelivery;
use App\Models\SalesOrder;
use App\Models\SalesOrderLine;
use App\Models\Warehouse;
use App\Services\Customers\CustomerService;
use App\Services\Sales\SalesOrderService;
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

/** M008 sales orders: from accepted quote lines only; allocation via reservations; delivery notes issue stock. */
class SalesOrderController extends Controller
{
    public function __construct(private SalesOrderService $orders) {}

    public function index(): View
    {
        return view('orders.index', [
            'states'     => config('workflows.definitions.sales_order.states'),
            'awaiting'   => SalesOrder::where('status', 'pending_approval')->count(),
            'backorders' => SalesOrder::where('status', 'confirmed')->whereIn('fulfilment', ['unallocated', 'partially_allocated'])->count(),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $query = SalesOrder::query()->with(['customer:id,code,name', 'warehouse:id,code', 'quotation:id,number,version']);
        $status = $request->input('status', 'open');
        match ($status) {
            'open'       => $query->whereIn('status', ['draft', 'pending_approval', 'confirmed']),
            'backorders' => $query->where('status', 'confirmed')->whereIn('fulfilment', ['unallocated', 'partially_allocated', 'partially_delivered']),
            'all'        => null,
            default      => $query->where('status', $status),
        };

        return DataTable::respond($request, $query, [
            'number'   => ['search' => ['number', 'customer_reference'], 'order' => 'number'],
            'customer' => ['search' => fn (Builder $w, string $like) => $w->orWhereHas('customer', fn ($q) => $q->where('name', 'like', $like)->orWhere('code', 'like', $like))],
            'date'     => ['order' => 'order_date'],
            'required' => ['order' => 'required_date'],
            'total'    => ['order' => 'total'],
            'status'   => ['order' => 'status'],
            'fulfil'   => ['order' => 'fulfilment'],
        ], fn (SalesOrder $o) => [
            'number'   => '<a href="' . route('orders.show', $o) . '" class="sku-link">' . e($o->number) . '</a><div class="muted small">' . e($o->quotation ? 'from ' . $o->quotation->reference() : 'Counter sale') . ($o->customer_reference ? ' · LPO ' . e($o->customer_reference) : '') . '</div>',
            'customer' => e($o->customer?->name) . '<div class="muted small">' . e($o->customer?->code) . ' · ' . e($o->warehouse?->code) . '</div>',
            'date'     => e($o->order_date->format('d M Y')),
            'required' => $o->required_date ? e($o->required_date->format('d M Y')) : '<span class="muted">—</span>',
            'total'    => 'KES ' . number_format((float) $o->total, 2) . '<div class="muted small">' . e(ucfirst($o->payment_mode)) . '</div>',
            'status'   => $o->statusBadge(),
            'fulfil'   => $o->fulfilmentBadge(),
            'actions'  => '<div class="actions"><a href="' . route('orders.show', $o) . '" class="btn btn-secondary btn-sm">Open</a></div>',
        ], fn (Builder $q) => $q->orderByDesc('order_date')->orderByDesc('number'));
    }

    public function show(SalesOrder $order, CustomerService $customers): View
    {
        $order->load(['customer', 'quotation', 'acceptance', 'branch', 'warehouse', 'creator', 'confirmer', 'lines.product.baseUnit', 'lines.quotationLine', 'deliveries.lines', 'deliveries.creator']);
        $order->lines->each(fn (SalesOrderLine $l) => $this->orders->syncReserved($l));
        $this->orders->refreshFulfilment($order);

        return view('orders.show', [
            'order'      => $order,
            'exposure'   => $customers->exposure($order->customer, $order->id),
            'warehouses' => Warehouse::where('is_active', true)->orderBy('code')->get()->mapWithKeys(fn ($w) => [$w->id => "{$w->code} — {$w->name}"]),
            'canDeliver' => $order->status === 'confirmed' && Gate::allows('orders.deliver') && $order->lines->sum(fn ($l) => (float) $l->quantity_reserved) > 0,
            'canEdit'    => in_array($order->status, ['draft', 'pending_approval', 'confirmed'], true) && Gate::allows('orders.create'),
            'canMove'    => $this->orders->canChangeWarehouse($order),
            'elsewhere'  => $order->status === 'confirmed' ? $this->orders->availableElsewhere($order) : [],
        ]);
    }

    public function update(Request $request, SalesOrder $order): RedirectResponse
    {
        $data = $request->validate([
            'warehouse_id'       => ['nullable', Rule::exists('warehouses', 'id')->where('is_active', true)],
            'required_date'      => ['nullable', 'date'],
            'customer_reference' => ['nullable', 'string', 'max:60'],
            'delivery_address'   => ['nullable', 'string', 'max:255'],
            'notes'              => ['nullable', 'string', 'max:2000'],
        ]);
        $this->orders->update($order, array_filter($data, fn ($v, $k) => $k !== 'warehouse_id' || filled($v), ARRAY_FILTER_USE_BOTH));

        return redirect()->route('orders.show', $order)->with('status', 'Order saved.');
    }

    public function allocate(Request $request, SalesOrder $order): RedirectResponse
    {
        $short = $this->orders->allocate($order, $request->user());
        if (! $short) {
            return redirect()->route('orders.show', $order)->with('status', 'All lines allocated — ready to deliver.');
        }

        return redirect()->route('orders.show', $order)->withErrors(collect($short)->map(fn ($m, $no) => "Line {$no}: {$m}")->values()->all(), 'allocation');
    }

    public function release(Request $request, SalesOrder $order, SalesOrderLine $line): RedirectResponse
    {
        abort_unless($line->sales_order_id === $order->id, 404);
        $this->orders->releaseLine($line, $request->user());
        $this->orders->refreshFulfilment($order);

        return redirect()->route('orders.show', $order)->with('status', "Line {$line->line_no} released back to stock.");
    }

    public function deliver(Request $request, SalesOrder $order): RedirectResponse
    {
        $data = $request->validate([
            'quantities'    => ['required', 'array'],
            'quantities.*'  => ['nullable', 'numeric', 'min:0'],
            'delivery_date' => ['required', 'date', 'before_or_equal:today'],
            'method'        => ['required', 'in:delivery,collection'],
            'received_by'   => ['nullable', 'string', 'max:120'],
            'vehicle_reg'   => ['nullable', 'string', 'max:15'],
            'notes'         => ['nullable', 'string', 'max:500'],
        ]);
        $dn = $this->orders->deliver($order, $data['quantities'], $data, $request->user());

        return redirect()->route('orders.show', $order)->with('status', "{$dn->number} posted — stock issued." . (config('sales.customer_emails.delivery', true) ? ' The customer is being emailed the delivery note.' : ''))->with('open_pdf', route('orders.delivery', [$order, $dn]));
    }

    public function print(SalesOrder $order): Response
    {
        $order->load(['customer.party', 'quotation', 'branch', 'warehouse.branch', 'lines.product.baseUnit', 'creator', 'confirmer']);
        $final = in_array($order->status, ['confirmed', 'completed', 'closed'], true);

        return Pdf::stream('orders.pdf', ['order' => $order], $order->number . '.pdf', [
            'title' => 'Order ' . $order->number, 'watermark' => $final ? null : strtoupper(strip_tags($order->statusBadge())),
        ]);
    }

    public function delivery(SalesOrder $order, SalesDelivery $delivery): Response
    {
        abort_unless($delivery->sales_order_id === $order->id, 404);
        $order->load(['customer.party', 'warehouse.branch']);
        $delivery->load(['lines.orderLine', 'lines.product.baseUnit', 'creator']);

        return Pdf::stream('orders.delivery-pdf', ['order' => $order, 'delivery' => $delivery], $delivery->number . '.pdf', ['title' => 'Delivery note ' . $delivery->number]);
    }
}
