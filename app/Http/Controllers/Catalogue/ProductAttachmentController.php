<?php

namespace App\Http\Controllers\Catalogue;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductAttachment;
use App\Services\Catalogue\ProductMediaService;
use App\Services\Files\FileServer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Private documents: served only here, after the products.view check on the route. */
class ProductAttachmentController extends Controller
{
    public function __construct(private ProductMediaService $media) {}

    public function store(Request $request, Product $product): RedirectResponse
    {
        $cfg  = config('inventory.products');
        $data = $request->validate([
            'file'  => ['required', 'file', 'mimes:' . implode(',', $cfg['attachment_mimes']), 'max:' . $cfg['attachment_max_kb']],
            'type'  => ['required', Rule::in(array_keys(ProductAttachment::TYPES))],
            'title' => ['nullable', 'string', 'max:190'],
        ], ['file.max' => 'Documents must be at most ' . round($cfg['attachment_max_kb'] / 1024) . ' MB.']);

        $doc = $this->media->addAttachment($product, $request->file('file'), $data['type'], $data['title'] ?? null, $request->user());

        return redirect()->route('products.show', [$product, 'documents'])->with('status', "\"{$doc->title}\" uploaded.");
    }

    public function show(Request $request, Product $product, ProductAttachment $attachment, FileServer $files): BinaryFileResponse
    {
        abort_unless($attachment->product_id === $product->id, 404);

        return $files->response($request, $attachment->path, public: false, download: $request->boolean('download'));
    }

    public function destroy(Product $product, ProductAttachment $attachment): RedirectResponse
    {
        abort_unless($attachment->product_id === $product->id, 404);
        $this->media->deleteAttachment($attachment);

        return redirect()->route('products.show', [$product, 'documents'])->with('status', "\"{$attachment->title}\" deleted.");
    }
}
