<?php

namespace App\Services\Catalogue;

use App\Models\Product;
use App\Models\ProductAttachment;
use App\Models\ProductImage;
use App\Models\User;
use App\Services\Files\FileServer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Product images  → files/products/{product_id}/{random}.{ext}       (public folder, served by /files)
 * Attachments     → files/product-docs/{product_id}/{random}.{ext}   (private, served by ProductAttachmentController)
 * Random names: URLs never change content (immutable caching) and cannot be guessed.
 */
class ProductMediaService
{
    /** @param UploadedFile[] $files */
    public function addImages(Product $product, array $files, ?User $by): int
    {
        $max   = (int) config('inventory.products.max_images', 20);
        $count = ProductImage::where('product_id', $product->id)->count();   // (relation is ordered; keep aggregates plain)

        if ($count + count($files) > $max) {
            throw ValidationException::withMessages(['images' => "A product can have at most {$max} images ({$count} already uploaded)."]);
        }

        $disk  = Storage::disk(FileServer::DISK);
        $order = (int) ProductImage::where('product_id', $product->id)->max('sort_order');
        $hasPrimary = ProductImage::where('product_id', $product->id)->where('is_primary', true)->exists();
        $added = 0;

        foreach ($files as $file) {
            $ext  = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension());
            $path = $disk->putFileAs("products/{$product->id}", $file, Str::random(32) . '.' . $ext);
            [$width, $height] = @getimagesize($file->getRealPath()) ?: [null, null];

            ProductImage::create([
                'product_id'    => $product->id,
                'path'          => $path,
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 190),
                'mime'          => $file->getMimeType(),
                'size'          => $file->getSize(),
                'width'         => $width,
                'height'        => $height,
                'is_primary'    => ! $hasPrimary && $added === 0,
                'sort_order'    => $order += 10,
                'uploaded_by'   => $by?->id,
            ]);
            $added++;
        }

        return $added;
    }

    public function makePrimary(ProductImage $image): void
    {
        DB::transaction(function () use ($image) {
            ProductImage::where('product_id', $image->product_id)->whereKeyNot($image->id)->where('is_primary', true)
                ->get()->each(fn (ProductImage $i) => $i->forceFill(['is_primary' => false])->save());
            $image->forceFill(['is_primary' => true])->save();
        });
    }

    /** Swap with the neighbour above/below. */
    public function move(ProductImage $image, string $direction): void
    {
        $neighbour = ProductImage::where('product_id', $image->product_id)
            ->where('sort_order', $direction === 'up' ? '<' : '>', $image->sort_order)
            ->orderBy('sort_order', $direction === 'up' ? 'desc' : 'asc')
            ->first();

        if (! $neighbour) {
            return;
        }

        DB::transaction(function () use ($image, $neighbour) {
            [$a, $b] = [$image->sort_order, $neighbour->sort_order];
            $image->forceFill(['sort_order' => $b])->saveQuietly();
            $neighbour->forceFill(['sort_order' => $a])->saveQuietly();
        });
    }

    public function deleteImage(ProductImage $image): void
    {
        DB::transaction(function () use ($image) {
            $wasPrimary = $image->is_primary;
            $productId  = $image->product_id;
            $image->delete();

            if ($wasPrimary && $next = ProductImage::where('product_id', $productId)->orderBy('sort_order')->first()) {
                $next->forceFill(['is_primary' => true])->save();
            }
        });

        DB::afterCommit(fn () => Storage::disk(FileServer::DISK)->delete($image->path));
    }

    public function addAttachment(Product $product, UploadedFile $file, string $type, ?string $title, ?User $by): ProductAttachment
    {
        $ext  = strtolower($file->getClientOriginalExtension() ?: ($file->guessExtension() ?: 'bin'));
        $path = Storage::disk(FileServer::DISK)->putFileAs("product-docs/{$product->id}", $file, Str::random(32) . '.' . $ext);

        return ProductAttachment::create([
            'product_id'    => $product->id,
            'type'          => $type,
            'title'         => mb_substr($title ?: pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 0, 190),
            'path'          => $path,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 190),
            'mime'          => $file->getMimeType(),
            'size'          => $file->getSize(),
            'uploaded_by'   => $by?->id,
        ]);
    }

    public function deleteAttachment(ProductAttachment $attachment): void
    {
        $attachment->delete();
        DB::afterCommit(fn () => Storage::disk(FileServer::DISK)->delete($attachment->path));
    }

    /** Remove every file of a product being deleted (rows cascade in the DB). */
    public function purge(Product $product): void
    {
        DB::afterCommit(function () use ($product) {
            $disk = Storage::disk(FileServer::DISK);
            $disk->deleteDirectory("products/{$product->id}");
            $disk->deleteDirectory("product-docs/{$product->id}");
        });
    }
}
