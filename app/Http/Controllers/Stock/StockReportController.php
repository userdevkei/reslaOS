<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\StockMove;
use App\Models\Warehouse;
use App\Services\Stock\Qty;
use App\Support\SimpleSheet;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Step 9 — stock reports. Each report returns columns + rows; the same data feeds the screen and the Excel export.
 * Column types: text | product (['id','sku','name']) | qty | money | date | link (['url','label'])
 */
class StockReportController extends Controller
{
    public const REPORTS = [
        'valuation'   => ['Stock valuation', 'By category and warehouse at weighted-average cost.', 'percent'],
        'stock-card'  => ['Stock card', 'Every movement of one product with running balance.', 'file-text'],
        'low-stock'   => ['Reorder / low stock', 'Available at or below reorder level, with quantity on order.', 'alert'],
        'slow-moving' => ['Slow-moving & dead stock', 'Stock with no outgoing movement for a period.', 'clock'],
        'movements'   => ['Movement summary', 'Quantities and values by movement type for a period.', 'activity'],
    ];

    public function hub(): View
    {
        return view('stock.reports.hub', ['reports' => self::REPORTS]);
    }

    public function show(Request $request, string $report): View
    {
        abort_unless(isset(self::REPORTS[$report]), 404);

        return view('stock.reports.show', [
            'key'        => $report,
            'report'     => self::REPORTS[$report],
            'reports'    => self::REPORTS,
            'result'     => $this->run($request, $report),
            'warehouses' => Warehouse::orderBy('code')->get(['id', 'code', 'name']),
            'categories' => Category::where('is_active', true)->orderBy('path')->pluck('path', 'id'),
            'product'    => $request->query('product') ? Product::find($request->query('product')) : null,
        ]);
    }

    public function export(Request $request, string $report): StreamedResponse
    {
        Gate::authorize('stock.export');

        if ($report === 'on-hand') {
            return $this->exportOnHand($request);
        }
        if ($report === 'ledger') {
            return $this->exportLedger($request);
        }
        abort_unless(isset(self::REPORTS[$report]), 404);

        $result = $this->run($request, $report);
        audit('export', 'Exported stock report: ' . self::REPORTS[$report][0], null, [], [], ['report' => $report, 'filters' => $request->query(), 'rows' => count($result['rows'])]);

        return SimpleSheet::download(
            $report . '-' . now()->format('Ymd-His') . '.xlsx',
            self::REPORTS[$report][0],
            array_column($result['columns'], 'label'),
            array_map(fn ($row) => $this->plainRow($result['columns'], $row), array_merge($result['rows'], $result['totals'] ? [$result['totals']] : [])),
            $result['meta'],
        );
    }

    /* ============================ Reports ============================ */

    private function run(Request $request, string $report): array
    {
        return match ($report) {
            'valuation'   => $this->valuation($request),
            'stock-card'  => $this->stockCard($request),
            'low-stock'   => $this->lowStock($request),
            'slow-moving' => $this->slowMoving($request),
            'movements'   => $this->movements($request),
        };
    }

    private function valuation(Request $request): array
    {
        $rows = DB::table('stock_balances as b')
            ->join('products as p', 'p.id', '=', 'b.product_id')
            ->join('categories as c', 'c.id', '=', 'p.category_id')
            ->join('warehouses as w', 'w.id', '=', 'b.warehouse_id')
            ->leftJoin('product_costs as pc', 'pc.product_id', '=', 'b.product_id')
            ->when($request->query('warehouse'), fn ($q, $w) => $q->where('b.warehouse_id', $w))
            ->groupBy('c.path', 'w.code')
            ->selectRaw('c.path as category, w.code as warehouse, COUNT(DISTINCT b.product_id) as products,
                         SUM(b.quantity) as qty, SUM(b.quantity * COALESCE(pc.avg_cost, 0)) as value,
                         SUM(CASE WHEN b.state IN (?, ?) THEN b.quantity * COALESCE(pc.avg_cost, 0) ELSE 0 END) as blocked_value,
                         SUM(CASE WHEN b.state = ? THEN b.quantity * COALESCE(pc.avg_cost, 0) ELSE 0 END) as transit_value', ['quarantine', 'damaged', 'in_transit'])
            ->havingRaw('SUM(b.quantity) <> 0')
            ->orderBy('c.path')->orderBy('w.code')
            ->get()
            ->map(fn ($r) => (array) $r)->all();

        return [
            'columns' => [
                'category' => ['label' => 'Category', 'type' => 'text'], 'warehouse' => ['label' => 'Warehouse', 'type' => 'text'],
                'products' => ['label' => 'Products', 'type' => 'qty'], 'qty' => ['label' => 'Quantity', 'type' => 'qty'],
                'blocked_value' => ['label' => 'Quarantine/damaged value', 'type' => 'money'], 'transit_value' => ['label' => 'In-transit value', 'type' => 'money'],
                'value' => ['label' => 'Total value (KES)', 'type' => 'money'],
            ],
            'rows'   => $rows,
            'totals' => $rows ? ['category' => 'Total', 'warehouse' => '', 'products' => null, 'qty' => array_sum(array_column($rows, 'qty')),
                                 'blocked_value' => array_sum(array_column($rows, 'blocked_value')), 'transit_value' => array_sum(array_column($rows, 'transit_value')),
                                 'value' => array_sum(array_column($rows, 'value'))] : null,
            'meta'   => ['As at ' . now()->format('d M Y H:i') . ' · weighted-average cost, excl. VAT'],
            'filters' => ['warehouse'],
        ];
    }

    private function stockCard(Request $request): array
    {
        $from = Carbon::parse($request->query('from', now()->startOfMonth()->toDateString()))->startOfDay();
        $to   = Carbon::parse($request->query('to', now()->toDateString()))->endOfDay();
        $product = $request->query('product') ? Product::find($request->query('product')) : null;
        $columns = [
            'date' => ['label' => 'Date', 'type' => 'date'], 'type' => ['label' => 'Movement', 'type' => 'text'],
            'reference' => ['label' => 'Reference', 'type' => 'link'], 'where' => ['label' => 'Warehouse / bin / lot', 'type' => 'text'],
            'in' => ['label' => 'In', 'type' => 'qty'], 'out' => ['label' => 'Out', 'type' => 'qty'],
            'balance' => ['label' => 'Balance', 'type' => 'qty'], 'cost' => ['label' => 'Unit cost', 'type' => 'money'], 'by' => ['label' => 'By', 'type' => 'text'],
        ];
        if (! $product) {
            return ['columns' => $columns, 'rows' => [], 'totals' => null, 'meta' => [], 'filters' => ['product', 'warehouse', 'dates'], 'empty' => 'Choose a product.'];
        }

        // Physical quantity only: holds (reserve/release) and status changes move nothing in or out.
        $skip = ['reserve', 'release', 'state_change'];
        $base = StockMove::where('product_id', $product->id)->whereNotIn('move_type', $skip)
            ->when($request->query('warehouse'), fn ($q, $w) => $q->where('warehouse_id', $w));
        if (! $request->query('warehouse')) {
            $base->whereNotIn('move_type', ['transfer_out', 'transfer_transit', 'transfer_in']); // company view: transfers net to zero
        }

        $opening = (float) (clone $base)->where('occurred_on', '<', $from->toDateString())->sum('quantity');
        $balance = $opening;
        $rows = [['date' => $from->toDateString(), 'type' => 'Opening balance', 'reference' => null, 'where' => '', 'in' => null, 'out' => null, 'balance' => $opening, 'cost' => null, 'by' => '']];
        $in = $out = 0.0;

        foreach ((clone $base)->whereBetween('occurred_on', [$from->toDateString(), $to->toDateString()])->with(['warehouse:id,code', 'bin:id,code', 'user'])->orderBy('occurred_on')->orderBy('seq')->cursor() as $m) {
            $q = (float) $m->quantity;
            $balance = round($balance + $q, 4);
            if ($q > 0) {
                $in += $q;
            } else {
                $out += -$q;
            }
            $rows[] = [
                'date' => $m->occurred_on->toDateString(), 'type' => StockMove::TYPES[$m->move_type][0] ?? $m->move_type,
                'reference' => $m->reference ? ['url' => $m->source_type === 'stock_document' ? route('stock.documents.show', $m->source_id) : null, 'label' => $m->reference] : null,
                'where' => trim($m->warehouse?->code . ($m->bin ? ' / ' . $m->bin->code : '') . ($m->lot ? ' / ' . $m->lot : '') . ($m->state !== 'available' ? ' (' . $m->state . ')' : '')),
                'in' => $q > 0 ? $q : null, 'out' => $q < 0 ? -$q : null, 'balance' => $balance, 'cost' => (float) $m->unit_cost, 'by' => $m->user?->name ?? 'System',
            ];
        }

        return [
            'columns' => $columns,
            'rows'    => $rows,
            'totals'  => ['date' => '', 'type' => 'Closing balance', 'reference' => null, 'where' => '', 'in' => $in, 'out' => $out, 'balance' => $balance, 'cost' => null, 'by' => ''],
            'meta'    => [$product->sku . ' — ' . $product->name, 'From ' . $from->format('d M Y') . ' to ' . $to->format('d M Y'),
                          $request->query('warehouse') ? 'Warehouse ' . Warehouse::find($request->query('warehouse'))?->code : 'All warehouses (transfers excluded)'],
            'filters' => ['product', 'warehouse', 'dates'],
        ];
    }

    private function lowStock(Request $request): array
    {
        $warehouse = $request->query('warehouse');
        $onOrder = DB::table('purchase_order_lines as l')->join('purchase_orders as o', 'o.id', '=', 'l.purchase_order_id')
            ->whereIn('o.status', ['approved', 'partially_received', 'submitted'])
            ->when($warehouse, fn ($q, $w) => $q->where('o.warehouse_id', $w))
            ->groupBy('l.product_id')->selectRaw('l.product_id, SUM(l.quantity - l.quantity_received) as qty')->pluck('qty', 'product_id');

        $available = DB::table('stock_balances')->where('state', 'available')
            ->when($warehouse, fn ($q, $w) => $q->where('warehouse_id', $w))
            ->groupBy('product_id')->selectRaw('product_id, SUM(quantity) as qty')->pluck('qty', 'product_id');

        $rows = Product::with(['category:id,name', 'baseUnit:id,code'])
            ->where('status', 'active')->where('product_type', 'stock')->whereNotNull('reorder_level')
            ->when($request->query('category') ? Category::find($request->query('category')) : null, fn ($q, $c) => $q->whereIn('category_id', array_merge([$c->id], $c->descendantIds())))
            ->orderBy('sku')->get()
            ->filter(fn ($p) => (float) ($available[$p->id] ?? 0) <= (float) $p->reorder_level);
        $lost = app(\App\Services\Crm\LostSaleService::class)->demand($rows->pluck('id')->all(), 90);   // RC-27
        $rows = $rows
            ->map(function ($p) use ($available, $onOrder, $lost) {
                $avail = (float) ($available[$p->id] ?? 0);
                $ordered = (float) ($onOrder[$p->id] ?? 0);
                $gap = (float) $p->reorder_level - $avail - $ordered;
                $suggest = $gap > 0 ? max($gap, (float) ($p->reorder_qty ?? 0)) : 0;

                return ['product' => ['id' => $p->id, 'sku' => $p->sku, 'name' => $p->name], 'category' => $p->category?->name, 'unit' => $p->baseUnit?->code,
                        'available' => $avail, 'reorder_level' => (float) $p->reorder_level, 'on_order' => $ordered,
                        'lost_90d' => (float) ($lost[$p->id]->qty ?? 0), 'suggested' => round($suggest, 4)];
            })->values()->all();

        return [
            'columns' => [
                'product' => ['label' => 'Product', 'type' => 'product'], 'category' => ['label' => 'Category', 'type' => 'text'], 'unit' => ['label' => 'Unit', 'type' => 'text'],
                'available' => ['label' => 'Available', 'type' => 'qty'], 'reorder_level' => ['label' => 'Reorder level', 'type' => 'qty'],
                'on_order' => ['label' => 'On order (open LPOs)', 'type' => 'qty'], 'lost_90d' => ['label' => 'Lost qty 90d', 'type' => 'qty'],
                'suggested' => ['label' => 'Suggested order', 'type' => 'qty'],
            ],
            'rows' => $rows, 'totals' => null,
            'meta' => ['As at ' . now()->format('d M Y H:i') . ($warehouse ? ' · ' . Warehouse::find($warehouse)?->code : ' · all warehouses'),
                       'Suggested = reorder level − available − on order, at least the reorder quantity. Lost qty 90d = demand turned away (no stock / lead time / price) — consider raising the reorder level where it is high. Assistive only: a person approves every LPO.'],
            'filters' => ['warehouse', 'category'],
        ];
    }

    private function slowMoving(Request $request): array
    {
        $days  = max(1, (int) $request->query('days', config('inventory.slow_moving_days', 90)));
        $since = now()->subDays($days);
        $warehouse = $request->query('warehouse');

        $rows = DB::table('stock_balances as b')
            ->join('products as p', 'p.id', '=', 'b.product_id')
            ->leftJoin('product_costs as pc', 'pc.product_id', '=', 'b.product_id')
            ->when($warehouse, fn ($q, $w) => $q->where('b.warehouse_id', $w))
            ->groupBy('p.id', 'p.sku', 'p.name', 'pc.avg_cost', 'pc.last_issued_at', 'pc.last_received_at')
            ->selectRaw('p.id, p.sku, p.name, SUM(b.quantity) as qty, COALESCE(pc.avg_cost, 0) as avg_cost, pc.last_issued_at, pc.last_received_at')
            ->havingRaw('SUM(b.quantity) > 0')
            ->where(fn ($q) => $q->whereNull('pc.last_issued_at')->orWhere('pc.last_issued_at', '<', $since))
            ->orderByRaw('SUM(b.quantity) * COALESCE(pc.avg_cost, 0) DESC')
            ->get()
            ->map(fn ($r) => [
                'product' => ['id' => $r->id, 'sku' => $r->sku, 'name' => $r->name],
                'qty' => (float) $r->qty, 'value' => round((float) $r->qty * (float) $r->avg_cost, 2),
                'last_out' => $r->last_issued_at ? Carbon::parse($r->last_issued_at)->toDateString() : null,
                'last_in' => $r->last_received_at ? Carbon::parse($r->last_received_at)->toDateString() : null,
                'idle' => $r->last_issued_at ? (int) Carbon::parse($r->last_issued_at)->diffInDays(now()) : null,
            ])->all();

        return [
            'columns' => [
                'product' => ['label' => 'Product', 'type' => 'product'], 'qty' => ['label' => 'On hand', 'type' => 'qty'], 'value' => ['label' => 'Value (KES)', 'type' => 'money'],
                'last_out' => ['label' => 'Last issued/sold', 'type' => 'date'], 'idle' => ['label' => 'Days idle', 'type' => 'qty'], 'last_in' => ['label' => 'Last received', 'type' => 'date'],
            ],
            'rows' => $rows,
            'totals' => $rows ? ['product' => ['id' => null, 'sku' => 'Total', 'name' => ''], 'qty' => array_sum(array_column($rows, 'qty')), 'value' => array_sum(array_column($rows, 'value')), 'last_out' => null, 'idle' => null, 'last_in' => null] : null,
            'meta' => ["No outgoing movement in the last {$days} days (never issued counts as idle)" . ($warehouse ? ' · ' . Warehouse::find($warehouse)?->code : '')],
            'filters' => ['warehouse', 'days'],
        ];
    }

    private function movements(Request $request): array
    {
        $from = Carbon::parse($request->query('from', now()->startOfMonth()->toDateString()))->toDateString();
        $to   = Carbon::parse($request->query('to', now()->toDateString()))->toDateString();

        $rows = DB::table('stock_moves')
            ->whereBetween('occurred_on', [$from, $to])
            ->when($request->query('warehouse'), fn ($q, $w) => $q->where('warehouse_id', $w))
            ->groupBy('move_type')
            ->selectRaw('move_type, COUNT(*) as line_count, SUM(CASE WHEN quantity > 0 THEN quantity ELSE 0 END) as qty_in,
                         SUM(CASE WHEN quantity < 0 THEN -quantity ELSE 0 END) as qty_out, SUM(value) as value')
            ->orderBy('move_type')->get()
            ->map(fn ($r) => ['type' => StockMove::TYPES[$r->move_type][0] ?? $r->move_type, 'lines' => (int) $r->line_count,
                              'qty_in' => (float) $r->qty_in, 'qty_out' => (float) $r->qty_out, 'value' => (float) $r->value])->all();

        return [
            'columns' => ['type' => ['label' => 'Movement', 'type' => 'text'], 'lines' => ['label' => 'Ledger lines', 'type' => 'qty'],
                          'qty_in' => ['label' => 'Quantity in', 'type' => 'qty'], 'qty_out' => ['label' => 'Quantity out', 'type' => 'qty'],
                          'value' => ['label' => 'Net value (KES)', 'type' => 'money']],
            'rows' => $rows, 'totals' => null,
            'meta' => ["{$from} to {$to}" . ($request->query('warehouse') ? ' · ' . Warehouse::find($request->query('warehouse'))?->code : ' · all warehouses'),
                       'Reserve/release and transfer legs move stock between states/places: their net value is zero.'],
            'filters' => ['warehouse', 'dates'],
        ];
    }

    /* ============================ Exports from list pages ============================ */

    private function exportOnHand(Request $request): StreamedResponse
    {
        $rows = app(StockController::class)->onHandQuery($request)->orderBy('products.sku')->get()->map(function (Product $p) {
            $avg = (float) ($p->cost?->avg_cost ?? 0);

            return [$p->sku, $p->name, $p->category?->path, $p->baseUnit?->code, (float) $p->available_qty, (float) $p->reserved_qty,
                    (float) $p->blocked_qty, (float) $p->transit_qty, (float) $p->total_qty, $avg, round((float) $p->total_qty * $avg, 2),
                    $p->reorder_level === null ? null : (float) $p->reorder_level];
        });
        $wh = $request->query('warehouse') ? Warehouse::find($request->query('warehouse')) : null;
        audit('export', 'Exported stock on hand', null, [], [], ['filters' => $request->query(), 'rows' => $rows->count()]);

        return SimpleSheet::download('stock-on-hand-' . now()->format('Ymd-His') . '.xlsx', 'Stock on hand',
            ['SKU', 'Name', 'Category', 'Unit', 'Available', 'Reserved', 'Quarantine/damaged', 'In transit', 'Total', 'Avg cost', 'Value (KES)', 'Reorder level'],
            $rows, ['As at ' . now()->format('d M Y H:i') . ' · ' . ($wh ? $wh->code . ' — ' . $wh->name : 'All warehouses')]);
    }

    private function exportLedger(Request $request): StreamedResponse
    {
        $query = app(StockController::class)->ledgerQuery($request)->with(['product:id,sku,name', 'warehouse:id,code', 'bin:id,code', 'user'])->orderBy('seq');
        $count = (clone $query)->count();
        abort_if($count > 100000, 422, 'Too many rows — narrow the filters (max 100,000).');
        audit('export', 'Exported stock ledger', null, [], [], ['filters' => $request->query(), 'rows' => $count]);

        $rows = (function () use ($query) {
            foreach ($query->cursor() as $m) {
                yield [$m->seq, $m->occurred_on->toDateString(), StockMove::TYPES[$m->move_type][0] ?? $m->move_type, $m->product?->sku, $m->product?->name,
                       $m->warehouse?->code, $m->bin?->code, $m->lot, $m->state, (float) $m->quantity, (float) $m->unit_cost, (float) $m->value,
                       (float) $m->balance_after, $m->reference, $m->user?->name, $m->hash];
            }
        })();

        return SimpleSheet::download('stock-ledger-' . now()->format('Ymd-His') . '.xlsx', 'Stock ledger',
            ['Seq', 'Date', 'Movement', 'SKU', 'Product', 'Warehouse', 'Bin', 'Lot', 'State', 'Quantity', 'Unit cost', 'Value', 'Balance after', 'Reference', 'By', 'Hash'],
            $rows, ['Exported ' . now()->format('d M Y H:i')]);
    }

    private function plainRow(array $columns, array $row): array
    {
        $out = [];
        foreach ($columns as $key => $col) {
            $v = $row[$key] ?? null;
            $out[] = match ($col['type']) {
                'product' => is_array($v) ? trim(($v['sku'] ?? '') . ' — ' . ($v['name'] ?? ''), ' —') : $v,
                'link'    => is_array($v) ? $v['label'] : $v,
                'qty', 'money' => $v === null ? null : round((float) $v, $col['type'] === 'money' ? 2 : 4),
                default   => $v,
            };
        }

        return $out;
    }
}
