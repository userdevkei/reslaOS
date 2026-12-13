{{-- One editable LPO line. $i = index or "__i__", $l = array|PurchaseOrderLine|null --}}
@php
    $l = $l ?? [];
    $get = fn ($k) => is_array($l) ? ($l[$k] ?? null) : $l->{$k};
    $productId = $get('product_id');
    $label = is_array($l) ? ($l['product_label'] ?? null) : ($l->product ? $l->product->sku . ' — ' . $l->product->name : null);
@endphp
<div class="repeater-row line-row po-line" data-repeater-row>
    <div>
        <select name="lines[{{ $i }}][product_id]" data-remote="{{ route('products.search') }}" data-placeholder="SKU, OEM no. or name…" aria-label="Product" class="@error("lines.$i.product_id") is-invalid @enderror">
            @if ($productId)<option value="{{ $productId }}" selected>{{ $label ?? $productId }}</option>@else<option value="">SKU, OEM no. or name…</option>@endif
        </select>
        @error("lines.$i.product_id")<span class="error">{{ $message }}</span>@enderror
        <input type="text" name="lines[{{ $i }}][description]" value="{{ $get('description') }}" maxlength="255" class="input input-sm mt-1" placeholder="Note to supplier (optional)" aria-label="Description">
    </div>
    <div>
        <input type="number" step="any" min="0" name="lines[{{ $i }}][quantity]" value="{{ $get('quantity') !== null ? (float) $get('quantity') : '' }}" class="input @error("lines.$i.quantity") is-invalid @enderror" aria-label="Quantity" placeholder="Qty">
        @error("lines.$i.quantity")<span class="error">{{ $message }}</span>@enderror
    </div>
    <div>
        <input type="number" step="any" min="0" name="lines[{{ $i }}][unit_price]" value="{{ $get('unit_price') !== null ? (float) $get('unit_price') : '' }}" class="input @error("lines.$i.unit_price") is-invalid @enderror" aria-label="Unit price" placeholder="Price">
        @error("lines.$i.unit_price")<span class="error">{{ $message }}</span>@enderror
    </div>
    <input type="number" step="any" min="0" max="100" name="lines[{{ $i }}][discount_percent]" value="{{ $get('discount_percent') !== null ? (float) $get('discount_percent') : '' }}" class="input" aria-label="Discount %" placeholder="0">
    <select name="lines[{{ $i }}][tax_class_id]" aria-label="Tax class">
        <option value="">Product default</option>
        @foreach ($taxClasses as $t)
            <option value="{{ $t->id }}" @selected($get('tax_class_id') === $t->id)>{{ $t->code }}</option>
        @endforeach
    </select>
    <button type="button" class="btn btn-ghost-danger btn-sm" data-repeater-remove aria-label="Remove line"><x-icon name="trash"/></button>
</div>
