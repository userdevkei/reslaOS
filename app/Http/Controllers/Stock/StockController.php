<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\StockMove;
use App\Models\StockReservation;
use App\Models\Warehouse;
use App\Services\Stock\Qty;
use App\Services\Stock\StockService;
use App\Support\DataTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** M004 stock on hand, M005 ledger, reservations. */
class StockController extends Controller
{
    /* ============================ Stock on hand ============================ */

    public function index(): View
    {
        return view('stock.index', $this->filterOptions());
    }

    public function data(Request $request): JsonResponse
    {
        $query = $this->onHandQuery($request);

        return DataTable::respond($request, $query, [
            'product'    => ['search' => ['products.sku', 'products.name', 'products.oem_number'], 'order' => 'products.sku'],
            'category'   => [],
            'available'  => ['order' => 'available_qty'],
            'reserved'   => ['order' => 'reserved_qty'],
            'blocked'    => ['order' => 'blocked_qty'],
            'transit'    => ['order' => 'transit_qty'],
            'total'      => ['order' => 'total_qty'],
            'avg_cost'   => [],
            'value'      => [],
        ], function (Product $p) use ($request) {
            $total = (float) $p->total_qty;
            $avg   = (float) ($p->cost?->avg_cost ?? 0);
            $low   = $p->reorder_level !== null && (float) $p->available_qty <= (float) $p->reorder_level;

            return [
                'product'   => '<a href="' . route('products.show', [$p, 'stock']) . '" class="sku-link">' . e($p->sku) . '</a><div class="muted small">' . e($p->name) . '</div>',
                'category'  => e($p->category?->name),
                'available' => '<span class="' . ($low ? 'text-danger strong' : '') . '">' . e(Qty::show($p->available_qty)) . '</span>' . ($low ? ' <span class="badge badge-danger" title="At or below reorder level ' . e(Qty::show($p->reorder_level)) . '">Low</span>' : ''),
                'reserved'  => $this->num($p->reserved_qty),
                'blocked'   => $this->num($p->blocked_qty),
                'transit'   => $this->num($p->transit_qty),
                'total'     => '<span class="strong">' . e(Qty::show($total)) . '</span> <span class="muted small">' . e($p->baseUnit?->code) . '</span>',
                'avg_cost'  => $avg ? number_format($avg, 2) : '<span class="muted">—</span>',
                'value'     => number_format($total * $avg, 2),
                'actions'   => '<div class="actions"><a href="' . route('stock.reports.show', ['stock-card', 'product' => $p->id, 'warehouse' => $request->input('warehouse')]) . '" class="btn btn-secondary btn-sm">Stock card</a></div>',
            ];
        }, fn (Builder $q) => $q->orderBy('products.sku'));
    }

    /** Products with per-state sums for the chosen warehouse (or all). Shared with the Excel export. */
    public function onHandQuery(Request $request): Builder
    {
        $warehouse = $request->input('warehouse');
        $sum = function (array $states) use ($warehouse) {
            return fn ($q) => $q->whereIn('state', $states)->when($warehouse, fn ($w) => $w->where('warehouse_id', $warehouse));
        };

        $query = Product::query()
            ->select('products.*')
            ->where('products.product_type', '!=', 'service')
            ->with(['category:id,name,path', 'baseUnit:id,code', 'cost'])
            ->withSum(['balances as available_qty' => $sum(['available'])], 'quantity')
            ->withSum(['balances as reserved_qty' => $sum(['reserved'])], 'quantity')
            ->withSum(['balances as blocked_qty' => $sum(['quarantine', 'damaged'])], 'quantity')
            ->withSum(['balances as transit_qty' => $sum(['in_transit'])], 'quantity')
            ->withSum(['balances as total_qty' => $sum(array_keys(config('inventory.stock_states')))], 'quantity');

        if (filled($c = $request->input('category')) && $cat = Category::find($c)) {
            $query->whereIn('products.category_id', array_merge([$cat->id], $cat->descendantIds()));
        }

        $hasStock = fn ($q) => $q->where('quantity', '!=', 0)->when($warehouse, fn ($w) => $w->where('warehouse_id', $warehouse));
        match ($request->input('show', 'in_stock')) {
            'in_stock' => $query->whereHas('balances', $hasStock),
            'low'      => $query->whereNotNull('products.reorder_level')->where('products.status', 'active')
                ->whereRaw('COALESCE((SELECT SUM(b.quantity) FROM stock_balances b WHERE b.product_id = products.id AND b.state = ?' . ($warehouse ? ' AND b.warehouse_id = ?' : '') . '), 0) <= products.reorder_level',
                    $warehouse ? ['available', $warehouse] : ['available']),
            'negative' => $query->whereHas('balances', fn ($q) => $q->where('quantity', '<', 0)->when($warehouse, fn ($w) => $w->where('warehouse_id', $warehouse))),
            default    => $query->whereIn('products.status', ['active', 'inactive', 'superseded', 'draft']),
        };

        return $query;
    }

    /* ============================ Ledger (M005) ============================ */

    public function ledger(Request $request): View
    {
        return view('stock.ledger', $this->filterOptions() + [
            'product' => $request->query('product') ? Product::find($request->query('product')) : null,
        ]);
    }

    public function ledgerData(Request $request): JsonResponse
    {
        $query = $this->ledgerQuery($request)->with(['product:id,sku,name', 'warehouse:id,code', 'bin:id,code', 'user']);

        return DataTable::respond($request, $query, [
            'seq'       => ['order' => 'seq'],
            'date'      => ['order' => 'occurred_on'],
            'type'      => ['order' => 'move_type'],
            'product'   => ['search' => fn (Builder $w, string $like) => $w->orWhereHas('product', fn ($p) => $p->where('sku', 'like', $like)->orWhere('name', 'like', $like))],
            'where'     => [],
            'quantity'  => ['order' => 'quantity'],
            'cost'      => [],
            'value'     => ['order' => 'value'],
            'balance'   => [],
            'reference' => ['search' => ['reference', 'lot']],
        ], fn (StockMove $m) => [
            'seq'       => '<span class="mono muted">' . $m->seq . '</span>',
            'date'      => e($m->occurred_on->format('d M Y')) . '<div class="muted small">' . e(local_datetime($m->created_at)) . '</div>',
            'type'      => $m->typeBadge(),
            'product'   => '<a href="' . route('products.show', [$m->product_id, 'stock']) . '" class="sku-link">' . e($m->product?->sku) . '</a><div class="muted small">' . e($m->product?->name) . '</div>',
            'where'     => e($m->warehouse?->code) . ($m->bin ? ' · ' . e($m->bin->code) : '') . ($m->lot ? '<div class="muted small">Lot ' . e($m->lot) . '</div>' : '')
                         . '<div class="muted small">' . e(config("inventory.stock_states.{$m->state}") ?? $m->state) . '</div>',
            'quantity'  => '<span class="strong ' . ((float) $m->quantity < 0 ? 'text-danger' : 'text-success') . '">' . ((float) $m->quantity > 0 ? '+' : '') . e(Qty::show($m->quantity)) . '</span>',
            'cost'      => number_format((float) $m->unit_cost, 2),
            'value'     => number_format((float) $m->value, 2),
            'balance'   => e(Qty::show($m->balance_after)),
            'reference' => $this->referenceLink($m) . '<div class="muted small">' . e($m->user?->name ?? 'System') . '</div>',
        ], fn (Builder $q) => $q->orderByDesc('seq'));
    }

    public function ledgerQuery(Request $request): Builder
    {
        return StockMove::query()
            ->when($request->input('product'), fn ($q, $p) => $q->where('product_id', $p))
            ->when($request->input('warehouse'), fn ($q, $w) => $q->where('warehouse_id', $w))
            ->when($request->input('type'), fn ($q, $t) => $q->where('move_type', $t))
            ->when($request->input('from'), fn ($q, $d) => $q->whereDate('occurred_on', '>=', $d))
            ->when($request->input('to'), fn ($q, $d) => $q->whereDate('occurred_on', '<=', $d))
            ->when(! $request->boolean('include_holds'), fn ($q) => $q->whereNotIn('move_type', ['reserve', 'release']));
    }

    /* ============================ Reservations ============================ */

    public function reservations(): View
    {
        return view('stock.reservations', $this->filterOptions() + ['sources' => StockReservation::SOURCES]);
    }

    public function reservationsData(Request $request): JsonResponse
    {
        $query = StockReservation::query()->with(['product:id,sku,name', 'warehouse:id,code', 'creator'])
            ->when($request->input('status', 'active'), fn ($q, $s) => $s === 'all' ? $q : $q->where('status', $s))
            ->when($request->input('warehouse'), fn ($q, $w) => $q->where('warehouse_id', $w));
        $canManage = Gate::allows('stock.reserve_manage');

        return DataTable::respond($request, $query, [
            'number'   => ['search' => ['number', 'source_reference', 'customer_name'], 'order' => 'number'],
            'product'  => ['search' => fn (Builder $w, string $like) => $w->orWhereHas('product', fn ($p) => $p->where('sku', 'like', $like)->orWhere('name', 'like', $like))],
            'quantity' => ['order' => 'quantity'],
            'source'   => [],
            'expires'  => ['order' => 'expires_at'],
            'status'   => ['order' => 'status'],
        ], fn (StockReservation $r) => [
            'number'   => '<span class="sku-link">' . e($r->number) . '</span><div class="muted small">' . e(local_datetime($r->created_at)) . ' · ' . e($r->creator?->name ?? 'API') . '</div>',
            'product'  => '<a href="' . route('products.show', [$r->product_id, 'stock']) . '" class="sku-link">' . e($r->product?->sku) . '</a><div class="muted small">' . e($r->product?->name) . ' · ' . e($r->warehouse?->code) . '</div>',
            'quantity' => '<span class="strong">' . e(Qty::show($r->open())) . '</span> <span class="muted small">open of ' . e(Qty::show($r->quantity)) . '</span>'
                        . ((float) $r->quantity_issued ? '<div class="muted small">' . e(Qty::show($r->quantity_issued)) . ' issued</div>' : ''),
            'source'   => e(StockReservation::SOURCES[$r->source_type] ?? $r->source_type) . ($r->source_reference ? ' <span class="mono">' . e($r->source_reference) . '</span>' : '')
                        . ($r->customer_name ? '<div class="muted small">' . e($r->customer_name) . '</div>' : ''),
            'expires'  => $r->expires_at ? e(local_datetime($r->expires_at)) . ($r->status === 'active' && $r->expires_at->isPast() ? ' <span class="badge badge-warning">Due</span>' : '') : '<span class="muted">Never</span>',
            'status'   => $r->statusBadge(),
            'actions'  => view('stock.partials.reservation-actions', ['r' => $r, 'canManage' => $canManage || $r->created_by === auth()->id()])->render(),
        ], fn (Builder $q) => $q->orderByDesc('created_at'));
    }

    public function reserve(Request $request, StockService $stock): RedirectResponse
    {
        $data = $request->validate([
            'product_id'       => ['required', Rule::exists('products', 'id')],
            'warehouse_id'     => ['required', Rule::exists('warehouses', 'id')],
            'quantity'         => ['required', 'numeric', 'gt:0'],
            'source_type'      => ['required', Rule::in(array_keys(StockReservation::SOURCES))],
            'source_reference' => ['nullable', 'string', 'max:60'],
            'customer_name'    => ['nullable', 'string', 'max:190'],
            'expires_at'       => ['nullable', 'date', 'after:now'],
            'notes'            => ['nullable', 'string', 'max:255'],
        ], [], ['product_id' => 'product', 'warehouse_id' => 'warehouse']);

        $r = $stock->reserve(Product::findOrFail($data['product_id']), Warehouse::findOrFail($data['warehouse_id']), (float) $data['quantity'], [
            'source_type' => $data['source_type'], 'source_reference' => $data['source_reference'] ?? null, 'customer_name' => $data['customer_name'] ?? null,
            'notes' => $data['notes'] ?? null,
        ] + (filled($data['expires_at'] ?? null) ? ['expires_at' => \Illuminate\Support\Carbon::parse($data['expires_at'])] : []), $request->user());

        return back()->with('status', "Reserved " . Qty::show($r->quantity) . " × {$r->product->sku} ({$r->number}).");
    }

    public function reservationAction(Request $request, StockReservation $reservation, string $action, StockService $stock): RedirectResponse
    {
        abort_unless(Gate::allows('stock.reserve_manage') || ($reservation->created_by === $request->user()->id && Gate::allows('stock.reserve')), 403);
        $qty = $request->validate(['quantity' => ['nullable', 'numeric', 'gt:0'], 'reference' => ['nullable', 'string', 'max:60']]);

        if ($action === 'release') {
            $stock->release($reservation, filled($qty['quantity'] ?? null) ? (float) $qty['quantity'] : null, $request->user());

            return back()->with('status', "{$reservation->number}: released.");
        }
        if ($action === 'issue') {
            Gate::authorize('stock.issue');
            $stock->issue($reservation, (float) ($qty['quantity'] ?? $reservation->open()), $qty['reference'] ?? null, $request->user());

            return back()->with('status', "{$reservation->number}: issued.");
        }

        abort(404);
    }

    /* ------------------------------------------------------------------ */

    private function num($v): string
    {
        return (float) $v == 0.0 ? '<span class="muted">0</span>' : e(Qty::show($v));
    }

    private function referenceLink(StockMove $m): string
    {
        if ($m->source_type === 'stock_document' && $m->source_id) {
            return '<a href="' . route('stock.documents.show', $m->source_id) . '" class="sku-link">' . e($m->reference) . '</a>';
        }

        return '<span class="mono">' . e($m->reference ?? '—') . '</span>';
    }

    private function filterOptions(): array
    {
        return [
            'warehouses' => Warehouse::orderBy('code')->get(['id', 'code', 'name']),
            'categories' => Category::where('is_active', true)->orderBy('path')->pluck('path', 'id'),
            'moveTypes'  => collect(StockMove::TYPES)->map(fn ($t) => $t[0]),
        ];
    }
}
