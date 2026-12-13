<?php

namespace App\Http\Controllers\Catalogue;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\VehicleModel;
use App\Services\Catalogue\SupersessionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Counter lookup: type any number (SKU, OEM, alternate, supplier, barcode) or filter by vehicle.
 * Every hit shows what to SELL: itself when current, else the verified replacement (M038).
 */
class PartLookupController extends Controller
{
    public function __invoke(Request $request, SupersessionService $chain): View
    {
        $data = $request->validate([
            'q'       => ['nullable', 'string', 'max:100'],
            'vehicle' => ['nullable', 'string', 'size:12'],
            'year'    => ['nullable', 'integer', 'between:1950,2100'],
            'verified_only' => ['nullable', 'boolean'],
        ]);

        $results = collect();
        if (filled($data['q'] ?? null) || filled($data['vehicle'] ?? null)) {
            $q = trim((string) ($data['q'] ?? ''));

            $results = Product::query()
                ->with(['primaryImage', 'brand:id,name', 'category:id,path,name'])
                ->when($data['vehicle'] ?? null, fn (Builder $query, $modelId) => $query->with(['fitments' => fn ($f) => $f->where('vehicle_model_id', $modelId)]))
                ->when($q !== '', function (Builder $query) use ($q) {
                    $like = '%' . addcslashes($q, '%_\\') . '%';
                    $query->where(fn (Builder $w) => $w->where('name', 'like', $like)->orWhere->matchingNumber($q));
                })
                ->when($data['vehicle'] ?? null, fn (Builder $query, $modelId) => $query->whereHas('fitments', function (Builder $f) use ($modelId, $data, $request) {
                    $f->where('vehicle_model_id', $modelId)
                      ->when($data['year'] ?? null, fn ($w, $y) => $w->where(fn ($a) => $a->whereNull('year_from')->orWhere('year_from', '<=', $y))
                                                                       ->where(fn ($b) => $b->whereNull('year_to')->orWhere('year_to', '>=', $y)))
                      ->when($request->boolean('verified_only'), fn ($w) => $w->where('is_verified', true));
                }))
                ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'superseded' THEN 1 WHEN 'inactive' THEN 2 WHEN 'draft' THEN 3 ELSE 4 END")
                ->orderBy('sku')
                ->limit(50)
                ->get()
                ->map(fn (Product $p) => ['product' => $p, 'suggestion' => $chain->suggestion($p)]);
        }

        return view('products.lookup', [
            'results' => $results,
            'models'  => VehicleModel::with('make')->where('is_active', true)->get()->sortBy(fn ($m) => $m->getAuditLabel())->mapWithKeys(fn ($m) => [$m->id => $m->getAuditLabel()]),
            'searched' => filled($data['q'] ?? null) || filled($data['vehicle'] ?? null),
        ]);
    }
}
