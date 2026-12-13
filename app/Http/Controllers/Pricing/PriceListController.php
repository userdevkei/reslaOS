<?php

namespace App\Http\Controllers\Pricing;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Category;
use App\Models\PriceFloor;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use App\Services\Pricing\PricingService;
use App\Support\DataTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** M013 price lists (tiers, branch lists, quantity breaks, effective dates) and price floors. */
class PriceListController extends Controller
{
    public function index(): View
    {
        return view('pricing.index', [
            'lists'    => PriceList::with('branch:id,code,name')->withCount('items')->orderByDesc('is_default')->orderBy('name')->get(),
            'branches' => Branch::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'types'    => config('sales.price_list_types'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->listRules($request);
        $list = DB::transaction(function () use ($data, $request) {
            $list = PriceList::create($data + ['created_by' => $request->user()->id]);
            $this->oneDefault($list);

            // Optional: start from another list ± %.
            if ($from = $request->input('copy_from')) {
                $pct = (float) $request->input('adjust_percent', 0);
                PriceListItem::where('price_list_id', $from)->get()->each(fn (PriceListItem $i) => PriceListItem::create([
                    'price_list_id' => $list->id, 'product_id' => $i->product_id, 'min_quantity' => $i->min_quantity,
                    'price' => round((float) $i->price * (1 + $pct / 100), 2), 'valid_from' => $i->valid_from, 'valid_to' => $i->valid_to,
                    'updated_by' => $request->user()->id,
                ]));
            }

            return $list;
        });

        return redirect()->route('pricing.show', $list)->with('status', "Price list {$list->code} created.");
    }

    public function show(PriceList $list, PricingService $pricing): View
    {
        return view('pricing.show', [
            'list'     => $list->load('branch'),
            'branches' => Branch::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'types'    => config('sales.price_list_types'),
        ]);
    }

    public function update(Request $request, PriceList $list): RedirectResponse
    {
        $list->fill($this->listRules($request, $list))->save();
        $this->oneDefault($list);

        return redirect()->route('pricing.show', $list)->with('status', 'Price list saved.');
    }

    public function items(Request $request, PriceList $list, PricingService $pricing): JsonResponse
    {
        $showCost = Gate::allows('pricing.view_cost');
        $lost = null;
        $query = PriceListItem::query()->where('price_list_id', $list->id)->with(['product:id,sku,name,category_id,tax_class_id', 'product.taxClass:id,rate'])
            ->leftJoin('product_costs', 'product_costs.product_id', '=', 'price_list_items.product_id')
            ->select('price_list_items.*', 'product_costs.avg_cost');
        if ($request->input('when') === 'current') {
            $d = today()->toDateString();
            $query->where(fn ($w) => $w->whereNull('valid_from')->orWhere('valid_from', '<=', $d))->where(fn ($w) => $w->whereNull('valid_to')->orWhere('valid_to', '>=', $d));
        }

        return DataTable::respond($request, $query, [
            'product' => ['search' => fn (Builder $w, string $like) => $w->orWhereHas('product', fn ($q) => $q->where('sku', 'like', $like)->orWhere('name', 'like', $like))],
            'qty'     => ['order' => 'min_quantity'],
            'price'   => ['order' => 'price'],
            'margin'  => [],
            'valid'   => ['order' => 'valid_from'],
        ], function (PriceListItem $i) use ($list, $showCost, &$lost) {
            $lost ??= app(\App\Services\Crm\LostSaleService::class)->demand(null, 90);   // RC-27 price-gap signal
            $sig = $lost[$i->product_id] ?? null;
            $rate  = (float) ($i->product?->taxClass?->rate ?? 0);
            $excl  = $list->prices_include_vat && $rate ? (float) $i->price / (1 + $rate / 100) : (float) $i->price;
            $cost  = (float) $i->avg_cost;
            $margin = $showCost && $cost > 0 && $excl > 0 ? round(($excl - $cost) / $excl * 100, 1) : null;

            return [
                'product' => '<a href="' . route('products.show', $i->product_id) . '" class="sku-link">' . e($i->product?->sku) . '</a><div class="muted small">' . e($i->product?->name) . '</div>',
                'qty'     => e(rtrim(rtrim(number_format((float) $i->min_quantity, 4), '0'), '.')) . '+',
                'price'   => '<span class="strong">' . number_format((float) $i->price, 2) . '</span>' . ($list->prices_include_vat ? '<div class="muted small">' . number_format($excl, 2) . ' excl.</div>' : ''),
                'margin'  => $margin === null ? '<span class="muted">—</span>' : '<span class="' . ($margin < 0 ? 'text-danger strong' : '') . '">' . $margin . '%</span><div class="muted small">cost ' . number_format($cost, 2) . '</div>',
                'valid'   => e(($i->valid_from?->format('d M Y') ?? 'Always') . ' → ' . ($i->valid_to?->format('d M Y') ?? 'open'))
                    . ($sig && $sig->price_gap_count ? '<div><span class="badge badge-warning" title="Lost on price in the last 90 days">Lost on price ×' . $sig->price_gap_count
                        . ($sig->avg_gap_pct !== null ? ' · ' . ($sig->avg_gap_pct >= 0 ? $sig->avg_gap_pct . '% dearer' : abs($sig->avg_gap_pct) . '% cheaper') : '') . '</span></div>' : ''),
                'actions' => Gate::allows('pricing.manage')
                    ? '<div class="actions"><button type="button" class="btn btn-secondary btn-sm" data-edit-item=\'' . e(json_encode(['product_id' => $i->product_id, 'label' => $i->product?->sku . ' — ' . $i->product?->name, 'price' => (float) $i->price, 'min_quantity' => (float) $i->min_quantity, 'valid_from' => $i->valid_from?->toDateString(), 'valid_to' => $i->valid_to?->toDateString()])) . '\'>Edit</button>'
                      . '<form method="POST" action="' . route('pricing.items.destroy', [$list, $i]) . '" data-confirm="Remove this price?" data-confirm-button="Remove">' . csrf_field() . method_field('DELETE')
                      . '<button type="submit" class="btn btn-ghost-danger btn-sm" aria-label="Remove">✕</button></form></div>'
                    : '',
            ];
        }, fn (Builder $q) => $q->orderBy('price_list_items.created_at', 'desc'));
    }

    /** Add or replace a price (same product + min qty + valid_from = update). */
    public function itemStore(Request $request, PriceList $list): RedirectResponse
    {
        $data = $request->validate([
            'product_id'   => ['required', Rule::exists('products', 'id')],
            'price'        => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'min_quantity' => ['nullable', 'numeric', 'gt:0', 'max:9999999'],
            'valid_from'   => ['nullable', 'date'],
            'valid_to'     => ['nullable', 'date', 'after_or_equal:valid_from'],
        ]);
        $key = ['price_list_id' => $list->id, 'product_id' => $data['product_id'], 'min_quantity' => round((float) ($data['min_quantity'] ?? 1), 4), 'valid_from' => $data['valid_from'] ?? null];
        $item = PriceListItem::where($key)->first() ?? new PriceListItem($key);
        $item->fill(['price' => round((float) $data['price'], 4), 'valid_to' => $data['valid_to'] ?? null, 'updated_by' => $request->user()->id])->save();

        return redirect()->route('pricing.show', $list)->with('status', 'Price saved for ' . Product::find($data['product_id'])?->sku . '.');
    }

    public function itemDestroy(PriceList $list, PriceListItem $item): RedirectResponse
    {
        abort_unless($item->price_list_id === $list->id, 404);
        $item->delete();

        return redirect()->route('pricing.show', $list)->with('status', 'Price removed.');
    }

    /** Raise or lower every current price by a percentage (rounded to whole shillings). */
    public function adjust(Request $request, PriceList $list): RedirectResponse
    {
        $data = $request->validate(['percent' => ['required', 'numeric', 'between:-50,200', 'not_in:0'], 'reason' => ['required', 'string', 'max:255']]);
        $n = 0;
        DB::transaction(function () use ($list, $data, $request, &$n) {
            PriceListItem::where('price_list_id', $list->id)->lockForUpdate()->get()->each(function (PriceListItem $i) use ($data, $request, &$n) {
                $i->fill(['price' => round((float) $i->price * (1 + (float) $data['percent'] / 100)), 'updated_by' => $request->user()->id])->save();
                $n++;
            });
            audit('updated', "Price list {$list->code}: {$n} price(s) changed by {$data['percent']}% — {$data['reason']}", $list, [], [], ['percent' => (float) $data['percent']]);
        });

        return redirect()->route('pricing.show', $list)->with('status', "{$n} price(s) changed by {$data['percent']}%.");
    }

    /* ---------------- Excel ---------------- */

    public function template(PriceList $list, \App\Services\Pricing\PriceListSheet $sheet)
    {
        return \App\Support\SheetReader::download($sheet->template($list, Gate::allows('pricing.view_cost')), "price-list-{$list->code}-" . today()->format('Ymd') . '.xlsx');
    }

    public function import(Request $request, PriceList $list, \App\Services\Pricing\PriceListSheet $sheet): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:10240'], 'check_only' => ['nullable', 'boolean']]);
        $r = $sheet->import($list, $request->file('file'), $request->boolean('check_only'), $request->user());

        $msg = ($r['check_only'] ? 'Check passed — nothing saved yet: ' : 'Prices loaded: ') . "{$r['created']} new, {$r['updated']} changed, {$r['unchanged']} unchanged.";

        return redirect()->route('pricing.show', $list)->with('status', $msg . ($r['check_only'] ? ' Upload again without "Check only" to save.' : ''));
    }

    /* ---------------- floors ---------------- */

    public function floors(): View
    {
        return view('pricing.floors', [
            'floors'     => PriceFloor::with(['product:id,sku,name', 'category:id,name', 'branch:id,code'])->orderByRaw('product_id IS NULL, category_id IS NULL')->get(),
            'lostDemand' => app(\App\Services\Crm\LostSaleService::class)->demand(null, 90),   // RC-27
            'categories' => Category::orderBy('name')->pluck('name', 'id'),
            'branches'   => Branch::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function floorStore(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'scope'              => ['required', Rule::in(['product', 'category', 'all'])],
            'product_id'         => ['nullable', 'required_if:scope,product', Rule::exists('products', 'id')],
            'category_id'        => ['nullable', 'required_if:scope,category', Rule::exists('categories', 'id')],
            'branch_id'          => ['nullable', Rule::exists('branches', 'id')],
            'floor_price'        => ['nullable', 'numeric', 'gt:0', 'required_without:min_margin_percent'],
            'min_margin_percent' => ['nullable', 'numeric', 'between:-50,500'],
            'valid_from'         => ['nullable', 'date'],
            'valid_to'           => ['nullable', 'date', 'after_or_equal:valid_from'],
            'notes'              => ['nullable', 'string', 'max:255'],
        ], ['floor_price.required_without' => 'Give a minimum price or a minimum margin.']);
        PriceFloor::create([
            'product_id' => $data['scope'] === 'product' ? $data['product_id'] : null,
            'category_id' => $data['scope'] === 'category' ? $data['category_id'] : null,
            'created_by' => $request->user()->id,
        ] + array_intersect_key($data, array_flip(['branch_id', 'floor_price', 'min_margin_percent', 'valid_from', 'valid_to', 'notes'])));

        return redirect()->route('pricing.floors')->with('status', 'Floor rule saved.');
    }

    public function floorDestroy(PriceFloor $floor): RedirectResponse
    {
        $floor->delete();

        return redirect()->route('pricing.floors')->with('status', 'Floor rule removed.');
    }

    /* ------------------------------------------------------------------ */

    private function listRules(Request $request, ?PriceList $list = null): array
    {
        $data = $request->validate([
            'code'               => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('price_lists', 'code')->ignore($list?->id)],
            'name'               => ['required', 'string', 'max:120'],
            'type'               => ['required', Rule::in(array_keys(config('sales.price_list_types')))],
            'branch_id'          => ['nullable', Rule::exists('branches', 'id')],
            'prices_include_vat' => ['boolean'],
            'is_default'         => ['boolean'],
            'is_active'          => ['boolean'],
            'notes'              => ['nullable', 'string', 'max:255'],
            'copy_from'          => ['nullable', Rule::exists('price_lists', 'id')],
            'adjust_percent'     => ['nullable', 'numeric', 'between:-50,200'],
        ]);
        $data['code'] = strtoupper($data['code']);
        foreach (['prices_include_vat', 'is_default'] as $b) {
            $data[$b] = $request->boolean($b);
        }
        $data['is_active'] = $request->boolean('is_active', true);
        unset($data['copy_from'], $data['adjust_percent']);

        return $data;
    }

    /** One default list company-wide and one per branch. */
    private function oneDefault(PriceList $list): void
    {
        if ($list->is_default) {
            PriceList::where('is_default', true)->whereKeyNot($list->id)
                ->where(fn ($q) => $list->branch_id ? $q->where('branch_id', $list->branch_id) : $q->whereNull('branch_id'))
                ->update(['is_default' => false]);
        }
    }
}
