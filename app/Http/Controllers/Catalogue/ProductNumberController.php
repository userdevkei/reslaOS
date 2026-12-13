<?php

namespace App\Http\Controllers\Catalogue;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductNumber;
use App\Services\Catalogue\PartNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductNumberController extends Controller
{
    public function store(Request $request, Product $product): RedirectResponse
    {
        $data = $request->validate([
            'type'     => ['required', Rule::in(array_keys(ProductNumber::TYPES))],
            'number'   => ['required', 'string', 'max:60'],
            'brand_id' => ['nullable', Rule::exists('brands', 'id')],
            'notes'    => ['nullable', 'string', 'max:190'],
        ]);

        $norm = PartNumber::normalise($data['number']);
        if ($norm === null) {
            throw ValidationException::withMessages(['number' => 'Enter letters or digits.']);
        }
        if ($product->numbers()->where('type', $data['type'])->where('number_norm', $norm)->exists()) {
            throw ValidationException::withMessages(['number' => 'This product already has that number.']);
        }
        if ($data['type'] === 'barcode' && ProductNumber::where('type', 'barcode')->where('number_norm', $norm)->exists()) {
            throw ValidationException::withMessages(['number' => 'That barcode belongs to another product.']);
        }

        $number = $product->numbers()->create($data);

        return redirect()->route('products.show', [$product, 'numbers'])->with('status', "{$number->typeLabel()} {$number->number} added.");
    }

    public function destroy(Product $product, ProductNumber $number): RedirectResponse
    {
        abort_unless($number->product_id === $product->id, 404);
        $number->delete();

        return redirect()->route('products.show', [$product, 'numbers'])->with('status', "Number {$number->number} removed.");
    }
}
