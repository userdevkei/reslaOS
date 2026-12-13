<?php

namespace App\Http\Controllers\Catalogue;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\Catalogue\ProductService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Specifications: library attributes (typed) + free-form features unique to this product. */
class ProductSpecController extends Controller
{
    public function update(Request $request, Product $product, ProductService $products): RedirectResponse
    {
        $data = $request->validate([
            'attributes'            => ['nullable', 'array'],
            'attributes.*.value'    => ['nullable'],
            'attributes.*.value.*'  => ['nullable', 'string', 'max:190'],
            'attributes.*.source'   => ['nullable', 'string', 'max:120'],
            'features'              => ['nullable', 'array', 'max:100'],
            'features.*.label'      => ['nullable', 'string', 'max:120'],
            'features.*.value'      => ['nullable', 'string', 'max:500'],
            'features.*.unit'       => ['nullable', 'string', 'max:20'],
            'features.*.source'     => ['nullable', 'string', 'max:120'],
        ]);

        $products->syncSpecs($product, $data['attributes'] ?? [], $data['features'] ?? []);
        $product->touch();

        return redirect()->route('products.show', [$product, 'specs'])->with('status', 'Specifications saved.');
    }
}
