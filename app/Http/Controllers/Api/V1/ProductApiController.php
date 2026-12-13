<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductAttributeValue;
use App\Models\ProductFitment;
use App\Services\Catalogue\SupersessionService;
use App\Support\ApiError;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Read-only catalogue for channels (website, POS, partners). Scope: products:read. */
class ProductApiController extends Controller
{
    public function __construct(private SupersessionService $chain) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q'        => ['nullable', 'string', 'max:100'],
            'status'   => ['nullable', 'in:draft,active,inactive,discontinued,superseded'],
            'category' => ['nullable', 'string', 'max:20'],
            'updated_since' => ['nullable', 'date'],
            'page'     => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $page = Product::query()
            ->with(['category:id,code,name,path', 'brand:id,code,name', 'baseUnit:id,code', 'taxClass:id,code,rate', 'primaryImage'])
            ->when($data['q'] ?? null, function (Builder $q, $term) {
                $like = '%' . addcslashes($term, '%_\\') . '%';
                $q->where(fn (Builder $w) => $w->where('name', 'like', $like)->orWhere->matchingNumber($term));
            })
            ->when($data['status'] ?? 'active', fn (Builder $q, $s) => $q->where('status', $s))
            ->when($data['category'] ?? null, fn (Builder $q, $code) => $q->whereHas('category', fn ($c) => $c->where('code', strtoupper($code))))
            ->when($data['updated_since'] ?? null, fn (Builder $q, $d) => $q->where('updated_at', '>=', $d))
            ->orderBy('sku')
            ->paginate($data['per_page'] ?? 25);

        return response()->json([
            'data' => $page->getCollection()->map(fn (Product $p) => $this->summary($p))->values(),
            'meta' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    /** {sku} accepts the SKU (or the 12-char id). */
    public function show(string $sku): JsonResponse
    {
        $p = Product::where('sku', strtoupper($sku))->orWhere('id', $sku)
            ->with(['category', 'brand', 'baseUnit', 'taxClass', 'images', 'numbers.brand', 'specs.attribute', 'fitments.vehicleModel.make'])
            ->first();

        if (! $p) {
            return ApiError::response('not_found', 'Product not found.', 404);
        }

        return response()->json(['data' => $this->detail($p)]);
    }

    /** Counter / channel lookup by any number; tells the caller what to sell. */
    public function lookup(Request $request): JsonResponse
    {
        $data = $request->validate(['number' => ['required', 'string', 'min:2', 'max:60']]);

        $hits = Product::matchingNumber($data['number'])->with(['primaryImage', 'brand', 'category', 'baseUnit', 'taxClass'])->orderBy('sku')->limit(20)->get();

        return response()->json(['data' => $hits->map(function (Product $p) {
            $s = $this->chain->suggestion($p);

            return $this->summary($p) + [
                'sell'         => $s['sell'] ? ['id' => $s['sell']->id, 'sku' => $s['sell']->sku, 'name' => $s['sell']->name] : null,
                'sell_reason'  => $s['reason'],
                'chain'        => $s['chain']->map(fn ($l) => ['to_sku' => $l->newProduct->sku, 'quantity_ratio' => (float) $l->quantity_ratio, 'effective_from' => $l->effective_from->toDateString()])->values(),
                'alternatives' => $s['alternatives']->map(fn ($a) => ['id' => $a->id, 'sku' => $a->sku, 'name' => $a->name])->values(),
            ];
        })->values()]);
    }

    private function summary(Product $p): array
    {
        return [
            'id'          => $p->id,
            'sku'         => $p->sku,
            'name'        => $p->name,
            'oem_number'  => $p->oem_number,
            'type'        => $p->product_type,
            'genuineness' => $p->genuineness,
            'status'      => $p->status,
            'category'    => $p->category ? ['code' => $p->category->code, 'name' => $p->category->name, 'path' => $p->category->path] : null,
            'brand'       => $p->brand ? ['code' => $p->brand->code, 'name' => $p->brand->name] : null,
            'unit'        => $p->baseUnit?->code,
            'tax_class'   => $p->taxClass ? ['code' => $p->taxClass->code, 'rate' => (float) $p->taxClass->rate] : null,
            'image_url'   => $p->primaryImage ? $p->primaryImage->url() : null,
            'updated_at'  => $p->updated_at?->toIso8601String(),
        ];
    }

    private function detail(Product $p): array
    {
        $s = $this->chain->suggestion($p);

        return $this->summary($p) + [
            'description'    => $p->description,
            'tracking'       => $p->tracking,
            'effective_from' => $p->effective_from?->toDateString(),
            'effective_to'   => $p->effective_to?->toDateString(),
            'numbers'        => $p->numbers->map(fn ($n) => ['type' => $n->type, 'number' => $n->number, 'brand' => $n->brand?->name])->values(),
            'specifications' => $p->specs->map(fn (ProductAttributeValue $v) => [
                'code' => $v->attribute?->code, 'name' => $v->name(), 'value' => $v->display(), 'unit' => $v->unitLabel(),
            ])->values(),
            'fitment'        => $p->fitments->map(fn (ProductFitment $f) => [
                'make' => $f->vehicleModel?->make?->name, 'model' => $f->vehicleModel?->name, 'years' => $f->years(),
                'year_from' => $f->year_from, 'year_to' => $f->year_to, 'engine_code' => $f->engine_code, 'position' => $f->position, 'verified' => $f->is_verified, 'confidence' => $f->confidence(), 'evidence_source' => $f->evidence_source,
            ])->values(),
            'images'         => $p->images->map(fn ($i) => ['url' => $i->url(), 'caption' => $i->caption, 'primary' => $i->is_primary])->values(),
            'sell'           => $s['sell'] ? ['id' => $s['sell']->id, 'sku' => $s['sell']->sku, 'name' => $s['sell']->name] : null,
            'sell_reason'    => $s['reason'],
        ];
    }
}
