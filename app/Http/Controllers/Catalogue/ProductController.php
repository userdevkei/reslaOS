<?php

namespace App\Http\Controllers\Catalogue;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductAttachment;
use App\Models\ProductNumber;
use App\Models\ProductSupersession;
use App\Models\TaxClass;
use App\Models\Unit;
use App\Models\VehicleModel;
use App\Services\Catalogue\ProductMediaService;
use App\Services\Catalogue\ProductService;
use App\Services\Catalogue\SupersessionService;
use App\Support\DataTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProductController extends Controller
{
    public const TABS = [
        'details'      => ['Details', 'file-text'],
        'specs'        => ['Specifications', 'sliders'],
        'numbers'      => ['Part numbers', 'tag'],
        'fitment'      => ['Fitment', 'truck'],
        'stock'        => ['Stock', 'box'],
        'images'       => ['Images', 'image'],
        'documents'    => ['Documents', 'paperclip'],
        'supersession' => ['Supersession', 'repeat'],
        'history'      => ['History', 'activity'],
    ];

    public function __construct(private ProductService $products) {}

    public function index(): View
    {
        return view('products.index', $this->filterOptions());
    }

    public function data(Request $request): JsonResponse
    {
        $query = $this->filtered($request)->with(['primaryImage', 'category:id,name,path', 'brand:id,name', 'baseUnit:id,code']);

        return DataTable::respond($request, $query, [
            'image'       => [],
            'product'     => ['search' => ['sku', 'name'], 'order' => 'sku'],
            'oem_number'  => [
                'search' => function (Builder $w, string $like, string $term) {
                    $w->orWhere('oem_number', 'like', $like);
                    if ($norm = \App\Services\Catalogue\PartNumber::normalise($term)) {
                        $w->orWhere('oem_number_norm', 'like', $norm . '%')
                          ->orWhereHas('numbers', fn (Builder $n) => $n->where('number_norm', 'like', $norm . '%'));
                    }
                },
                'order' => 'oem_number',
            ],
            'category'    => ['order' => fn (Builder $q, string $dir) => $q->orderBy(Category::select('path')->whereColumn('categories.id', 'products.category_id'), $dir)],
            'brand'       => ['order' => fn (Builder $q, string $dir) => $q->orderBy(Brand::select('name')->whereColumn('brands.id', 'products.brand_id'), $dir)],
            'genuineness' => ['order' => 'genuineness'],
            'unit'        => [],
            'status'      => ['order' => 'status'],
        ], fn (Product $p) => [
            'image'       => view('products.partials.thumb', ['product' => $p])->render(),
            'product'     => '<a href="' . route('products.show', $p) . '" class="sku-link">' . e($p->sku) . '</a><div class="muted small">' . e($p->name) . '</div>',
            'oem_number'  => $p->oem_number ? '<span class="mono">' . e($p->oem_number) . '</span>' : '<span class="muted">—</span>',
            'category'    => e($p->category?->path ?? $p->category?->name),
            'brand'       => e($p->brand?->name ?? '—'),
            'genuineness' => e(Product::GENUINENESS[$p->genuineness] ?? $p->genuineness),
            'unit'        => e($p->baseUnit?->code),
            'status'      => $p->statusBadge(),
            'actions'     => '<div class="actions"><a href="' . route('products.show', $p) . '" class="btn btn-secondary btn-sm">' . (Gate::allows('products.update') ? 'Edit' : 'View') . '</a></div>',
        ], fn (Builder $q) => $q->orderBy('sku'));
    }

    public function create(Request $request): View
    {
        $product = new Product([
            'product_type' => 'stock',
            'tracking'     => 'none',
            'category_id'  => $request->query('category'),
        ]);

        return view('products.create', ['product' => $product, 'duplicates' => collect()] + $this->formOptions());
    }

    public function store(Request $request): RedirectResponse|View
    {
        $data = $this->validated($request);

        $duplicates = $this->products->possibleDuplicates($data['oem_number'] ?? null, $data['name']);
        if ($duplicates->isNotEmpty() && ! $request->boolean('confirm_duplicates')) {
            $request->flash();

            return view('products.create', ['product' => new Product($data), 'duplicates' => $duplicates] + $this->formOptions());
        }

        $data['source'] ??= 'manual';
        $product = $this->products->save(new Product(), $data, $request->user());

        return redirect()->route('products.show', [$product, 'specs'])
            ->with('status', "Product {$product->sku} created as draft. Add its specifications, numbers, fitment and images, then activate it.");
    }

    public function show(Product $product, string $tab = 'details'): View
    {
        abort_unless(array_key_exists($tab, self::TABS), 404);
        abort_if($tab === 'history' && Gate::denies('audit.view'), 403);
        $chain = app(SupersessionService::class);

        $product->load(['category', 'brand', 'baseUnit', 'taxClass', 'creator']);
        $canEdit = Gate::allows('products.update');
        $view    = ['product' => $product, 'tab' => $tab, 'tabs' => self::TABS, 'canEdit' => $canEdit, 'suggestion' => $chain->suggestion($product)];

        $view += match ($tab) {
            'details'      => $this->formOptions($product) + ['problems' => $product->status === 'draft' || $product->status === 'inactive' ? $this->products->activationProblems($product) : []],
            'specs'        => $this->specsTab($product),
            'numbers'      => ['numbers' => $product->numbers()->with('brand')->get(), 'brands' => Brand::where('is_active', true)->orderBy('name')->pluck('name', 'id'), 'types' => ProductNumber::TYPES,
                               'duplicates' => $this->products->possibleDuplicates($product->oem_number, null, $product, $product->numbers()->pluck('number')->all())],
            'fitment'      => ['fitments' => $product->fitments()->with(['vehicleModel.make', 'verifier'])->get()
                                   ->sortBy(fn ($f) => ($f->vehicleModel?->getAuditLabel() ?? '') . $f->year_from)->values(),
                               'models' => VehicleModel::with('make')->where('is_active', true)->get()->sortBy(fn ($m) => $m->getAuditLabel())
                                   ->mapWithKeys(fn ($m) => [$m->id => $m->getAuditLabel() . ($m->year_from ? " ({$m->year_from}–" . ($m->year_to ?? '') . ')' : '')])],
            'images'       => ['images' => $product->images()->get()],
            'stock'        => $this->stockTab($product),
            'documents'    => ['attachments' => $product->attachments()->with('uploader')->get(), 'types' => ProductAttachment::TYPES],
            'supersession' => [
                'outgoing'     => $product->supersededBy()->with(['newProduct', 'creator', 'verifier'])->latest()->get(),
                'incoming'     => $product->supersedes()->with(['oldProduct', 'creator', 'verifier'])->latest()->get(),
                'resolved'     => $chain->resolve($product),
                'types'        => ProductSupersession::TYPES,
            ],
            'history'      => ['history' => \App\Models\AuditLog::query()
                ->where(fn ($q) => $q->where(['subject_type' => $product->getMorphClass(), 'subject_id' => $product->id])
                    ->orWhere('meta', 'like', '%"product_id":"' . $product->id . '"%')
                    ->orWhere('meta', 'like', '%"related_product_id":"' . $product->id . '"%'))
                ->orderByDesc('seq')->limit(100)->get()],
        };

        return view('products.show', $view);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $data = $this->validated($request, $product);
        $this->products->save($product, $data, $request->user());

        return redirect()->route('products.show', $product)->with('status', 'Product saved.');
    }

    public function status(Request $request, Product $product): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(Product::MANUAL_STATUSES)]]);
        $this->products->changeStatus($product, $data['status']);

        return back()->with('status', "{$product->sku} is now " . strtolower($product->statusLabel()) . '.');
    }

    public function destroy(Product $product, ProductMediaService $media): RedirectResponse
    {
        if ($reason = $this->products->deleteBlocker($product)) {
            return back()->with('error', $reason);
        }

        DB::transaction(function () use ($product, $media) {
            $media->purge($product);
            $product->delete();
        });

        return redirect()->route('products.index')->with('status', "Draft product {$product->sku} deleted.");
    }

    /** Select options for product pickers (supersession links, lookups): ?q=… returns [{value,label}]. */
    public function search(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }
        $like = '%' . addcslashes($q, '%_\\') . '%';

        $items = Product::query()
            ->where(fn (Builder $w) => $w->where('sku', 'like', $like)->orWhere('name', 'like', $like)->orWhere->matchingNumber($q))
            ->when($request->query('except'), fn ($w, $id) => $w->whereKeyNot($id))
            ->orderBy('sku')->limit(30)->get(['id', 'sku', 'name', 'status']);

        return response()->json($items->map(fn (Product $p) => [
            'value' => $p->id,
            'label' => "{$p->sku} — {$p->name}" . ($p->status !== 'active' ? ' [' . $p->statusLabel() . ']' : ''),
        ]));
    }

    /* ------------------------------------------------------------------ */

    /**
     * Rows for the Specifications tab: the category template, every library attribute the product already has,
     * and any attribute picked from "Add from library" (?add[]=id — shown, saved only when the form is saved).
     */
    private function specsTab(Product $product): array
    {
        $specs    = $product->specs()->with('attribute')->get();
        $template = $this->products->templateAttributes($product->category);
        $extraIds = array_filter((array) request()->query('add', []), 'is_string');

        $rows = $template
            ->merge($specs->whereNotNull('attribute_id')->pluck('attribute')->filter())
            ->merge(\App\Models\ProductAttribute::whereIn('id', $extraIds)->get())
            ->unique('id')
            ->sortBy([['sort_order', 'asc'], ['name', 'asc']])
            ->values();

        return [
            'rows'        => $rows,
            'templateIds' => $template->pluck('id')->all(),
            'values'      => $specs->whereNotNull('attribute_id')->keyBy('attribute_id'),
            'features'    => $specs->whereNull('attribute_id')->values(),
            'available'   => \App\Models\ProductAttribute::where('is_active', true)->whereNotIn('id', $rows->pluck('id'))->orderBy('name')->get(),
        ];
    }

    private function stockTab(Product $product): array
    {
        abort_unless(Gate::allows('stock.view'), 403);

        return [
            'availability' => app(\App\Services\Stock\StockService::class)->availability($product),
            'cost'         => $product->cost()->first(),
            'reservations' => $product->reservations()->with(['warehouse:id,code', 'creator'])->where('status', 'active')->latest()->get(),
            'recentMoves'  => \App\Models\StockMove::with(['warehouse:id,code', 'bin:id,code', 'user'])->where('product_id', $product->id)
                ->whereNotIn('move_type', ['reserve', 'release'])->orderByDesc('seq')->limit(25)->get(),
            'onOrder'      => \App\Models\PurchaseOrderLine::with('order:id,number,status,expected_date')->where('product_id', $product->id)
                ->whereHas('order', fn ($q) => $q->whereIn('status', ['submitted', 'approved', 'partially_received']))->get()
                ->filter(fn ($l) => $l->outstanding() > 0),
            'states'       => config('inventory.stock_states'),
            // RC-27: demand turned away in the last 90 days, by reason
            'lostDemand'   => \App\Models\LostSale::where('product_id', $product->id)->where('occurred_at', '>=', now()->subDays(90))
                ->selectRaw('reason, COUNT(*) as cnt, SUM(quantity) as qty, SUM(estimated_value) as value, AVG(NULLIF(competitor_price, 0)) as comp, AVG(NULLIF(our_price, 0)) as ours')
                ->groupBy('reason')->orderByDesc('qty')->get(),
            'holds'        => \App\Models\StockHold::where('product_id', $product->id)->whereIn('status', ['held', 'release_requested'])->with('warehouse:id,code')->get(),
        ];
    }

    /** Shared by the list and the Excel export. */
    public function filtered(Request $request): Builder
    {
        $query = Product::query();

        if (filled($status = $request->input('status'))) {
            $status === 'current' ? $query->whereIn('status', ['draft', 'active', 'inactive']) : $query->where('status', $status);
        }
        if (filled($categoryId = $request->input('category')) && $category = Category::find($categoryId)) {
            $query->whereIn('category_id', array_merge([$category->id], $category->descendantIds()));
        }
        foreach (['brand' => 'brand_id', 'type' => 'product_type', 'genuineness' => 'genuineness'] as $input => $column) {
            if (filled($value = $request->input($input))) {
                $query->where($column, $value);
            }
        }
        if (filled($q = $request->input('q'))) {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $query->where(fn (Builder $w) => $w->where('sku', 'like', $like)->orWhere('name', 'like', $like)->orWhere->matchingNumber($q));
        }

        return $query;
    }

    private function validated(Request $request, ?Product $product = null): array
    {
        $data = $request->validate([
            'sku'              => ['required', 'string', 'max:40', 'regex:' . config('inventory.products.sku_pattern'),
                                   Rule::unique('products', 'sku')->ignore($product?->id)],
            'name'             => ['required', 'string', 'max:190'],
            'description'      => ['nullable', 'string', 'max:5000'],
            'product_type'     => ['required', Rule::in(array_keys(Product::TYPES))],
            // Active categories only — except the one the product already has.
            'category_id'      => ['required', Rule::exists('categories', 'id')->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $product?->category_id))],
            'brand_id'         => ['nullable', Rule::exists('brands', 'id')],
            'genuineness'      => ['nullable', Rule::in(array_keys(Product::GENUINENESS))],
            'oem_number'       => ['nullable', 'string', 'max:60'],
            'base_unit_id'     => ['nullable', Rule::exists('units', 'id')],
            'tax_class_id'     => ['nullable', Rule::exists('tax_classes', 'id')],
            'tracking'         => ['required', Rule::in(array_keys(Product::TRACKING))],
            'reorder_level'    => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'reorder_qty'      => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'effective_from'   => ['nullable', 'date'],
            'effective_to'     => ['nullable', 'date', 'after_or_equal:effective_from'],
            'source'           => ['nullable', Rule::in(array_keys(Product::SOURCES))],
            'source_reference' => ['nullable', 'string', 'max:190'],
        ], [
            'sku.regex' => 'Use capital letters, digits and - _ . / only (2–40 characters).',
        ], [
            'category_id' => 'category', 'brand_id' => 'brand', 'base_unit_id' => 'unit', 'tax_class_id' => 'tax class', 'oem_number' => 'OEM number',
        ]);

        $data['sku'] = strtoupper(trim($data['sku']));

        return $data;
    }

    private function filterOptions(): array
    {
        return [
            'categories' => Category::where('is_active', true)->orderBy('path')->get(['id', 'path', 'name', 'depth']),
            'brands'     => Brand::orderBy('name')->pluck('name', 'id'),
        ];
    }

    /** Active options only, plus whatever the product already uses (so an inactive current value still shows). */
    private function formOptions(?Product $product = null): array
    {
        $keep = fn (string $column) => fn ($q) => $q->where('is_active', true)->when($product?->{$column}, fn ($w, $id) => $w->orWhere('id', $id));

        $categories = Category::where($keep('category_id'))->orderBy('path')->get(['id', 'path', 'name', 'depth', 'default_unit_id', 'default_tax_class_id']);

        return [
            'categories'       => $categories,
            'categoryDefaults' => $categories->mapWithKeys(fn ($c) => [$c->id => ['base_unit_id' => $c->default_unit_id, 'tax_class_id' => $c->default_tax_class_id]]),
            'brands'           => Brand::where($keep('brand_id'))->orderBy('name')->get(['id', 'name', 'type']),
            'units'            => Unit::where($keep('base_unit_id'))->orderBy('code')->get(['id', 'code', 'name']),
            'taxClasses'       => TaxClass::where($keep('tax_class_id'))->orderByDesc('is_default')->orderBy('code')->get(['id', 'code', 'name']),
        ];
    }
}
