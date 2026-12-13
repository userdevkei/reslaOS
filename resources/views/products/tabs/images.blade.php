@php $cfg = config('inventory.products'); @endphp

@if ($canEdit)
    <form method="POST" action="{{ route('products.images.store', $product) }}" enctype="multipart/form-data" class="card" data-loading novalidate>
        @csrf
        <div class="card-header">
            <h2 class="card-title">Upload images</h2>
            <span class="muted small">{{ $images->count() }} / {{ $cfg['max_images'] }} · {{ strtoupper(implode(', ', $cfg['image_mimes'])) }} · max {{ round($cfg['image_max_kb'] / 1024) }} MB each</span>
        </div>
        <div class="card-body">
            <label class="dropzone" for="images_input">
                <x-icon name="upload"/>
                <span><span class="strong">Choose images</span> or drop them here — select several at once.</span>
                <input id="images_input" type="file" name="images[]" accept="{{ collect($cfg['image_mimes'])->map(fn ($m) => '.' . $m)->implode(',') }}" multiple data-preview-list="#image-previews">
            </label>
            <div id="image-previews" class="preview-list"></div>
            @error('images')<span class="error">{{ $message }}</span>@enderror
            @error('images.*')<span class="error">{{ $message }}</span>@enderror
        </div>
        <div class="card-footer-bar">
            <button type="submit" class="btn btn-primary" data-loading-text="Uploading…"><x-icon name="upload"/> Upload</button>
        </div>
    </form>
@endif

<div class="card">
    <div class="card-header"><h2 class="card-title">Gallery</h2><span class="muted small">The primary image is used in lists, quotes and the API.</span></div>
    @if ($images->isEmpty())
        <div class="empty">No images yet.</div>
    @else
        <div class="gallery">
            @foreach ($images as $img)
                <figure class="gallery-item {{ $img->is_primary ? 'is-primary' : '' }}">
                    <a href="{{ $img->url() }}" target="_blank" rel="noopener" class="gallery-img"><img src="{{ $img->url() }}" alt="{{ $img->caption ?? $product->name }}" loading="lazy"></a>
                    <figcaption>
                        @if ($img->is_primary)<span class="badge badge-success">Primary</span>@endif
                        <span class="muted small">{{ $img->width && $img->height ? $img->width . '×' . $img->height . ' · ' : '' }}{{ number_format($img->size / 1024) }} KB</span>
                        @if ($canEdit)
                            <form method="POST" action="{{ route('products.images.update', [$product, $img]) }}" class="caption-form">
                                @csrf @method('PUT')
                                <input type="hidden" name="action" value="caption">
                                <input type="text" name="caption" value="{{ $img->caption }}" maxlength="190" class="input" placeholder="Caption (optional)" aria-label="Caption">
                            </form>
                            <div class="actions">
                                @unless ($img->is_primary)
                                    <form method="POST" action="{{ route('products.images.update', [$product, $img]) }}">
                                        @csrf @method('PUT')<input type="hidden" name="action" value="primary">
                                        <button type="submit" class="btn btn-secondary btn-sm" title="Make primary"><x-icon name="star"/></button>
                                    </form>
                                @endunless
                                @foreach (['up' => 'arrow-left', 'down' => 'arrow-right'] as $dir => $icon)
                                    <form method="POST" action="{{ route('products.images.update', [$product, $img]) }}">
                                        @csrf @method('PUT')<input type="hidden" name="action" value="{{ $dir }}">
                                        <button type="submit" class="btn btn-ghost btn-sm" title="Move {{ $dir === 'up' ? 'earlier' : 'later' }}" @disabled(($dir === 'up' && $loop->parent->first) || ($dir === 'down' && $loop->parent->last))><x-icon :name="$icon"/></button>
                                    </form>
                                @endforeach
                                <form method="POST" action="{{ route('products.images.destroy', [$product, $img]) }}" data-confirm="Delete this image?" data-confirm-button="Delete">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn-ghost-danger btn-sm" aria-label="Delete"><x-icon name="trash"/></button>
                                </form>
                            </div>
                        @elseif ($img->caption)
                            <span class="small">{{ $img->caption }}</span>
                        @endif
                    </figcaption>
                </figure>
            @endforeach
        </div>
    @endif
</div>
