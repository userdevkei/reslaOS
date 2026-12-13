@php $img = $product->relationLoaded('primaryImage') ? $product->primaryImage : null; @endphp
@if ($img)
    <img src="{{ $img->url() }}" alt="" class="thumb" loading="lazy">
@else
    <span class="thumb thumb-empty"><x-icon name="image"/></span>
@endif
