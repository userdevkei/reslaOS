<?php

namespace App\Http\Controllers\Catalogue;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\Catalogue\ProductMediaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProductImageController extends Controller
{
    public function __construct(private ProductMediaService $media) {}

    public function store(Request $request, Product $product): RedirectResponse
    {
        $cfg = config('inventory.products');
        $request->validate([
            'images'   => ['required', 'array', 'min:1', 'max:' . $cfg['max_images']],
            'images.*' => ['file', 'image', 'mimes:' . implode(',', $cfg['image_mimes']), 'max:' . $cfg['image_max_kb'], 'dimensions:max_width=8000,max_height=8000'],
        ], [
            'images.*.max'   => 'Each image must be at most ' . round($cfg['image_max_kb'] / 1024) . ' MB.',
            'images.*.mimes' => 'Images must be ' . strtoupper(implode(', ', $cfg['image_mimes'])) . '.',
        ]);

        $added = $this->media->addImages($product, $request->file('images'), $request->user());

        return redirect()->route('products.show', [$product, 'images'])->with('status', "{$added} " . str('image')->plural($added) . ' uploaded.');
    }

    public function update(Request $request, Product $product, ProductImage $image): RedirectResponse
    {
        $this->owned($product, $image);
        $data = $request->validate([
            'action'  => ['required', Rule::in(['primary', 'up', 'down', 'caption'])],
            'caption' => ['nullable', 'string', 'max:190'],
        ]);

        match ($data['action']) {
            'primary' => $this->media->makePrimary($image),
            'caption' => $image->forceFill(['caption' => $data['caption'] ?? null])->save(),
            default   => $this->media->move($image, $data['action']),
        };

        return redirect()->route('products.show', [$product, 'images'])->with('status', 'Image updated.');
    }

    public function destroy(Product $product, ProductImage $image): RedirectResponse
    {
        $this->owned($product, $image);
        $this->media->deleteImage($image);

        return redirect()->route('products.show', [$product, 'images'])->with('status', 'Image deleted.');
    }

    private function owned(Product $product, ProductImage $image): void
    {
        abort_unless($image->product_id === $product->id, 404);
    }
}
