{{-- One counter-sale line. $i = index or "__i__", $l = old input array --}}
@php $pid = $l['product_id'] ?? null; @endphp
<div class="repeater-row counter-line" data-repeater-row data-counter-line>
    <div>
        <select name="lines[{{ $i }}][product_id]" data-remote="{{ route('products.search') }}" data-placeholder="Scan or type SKU, OEM no. or name…" aria-label="Product" class="@error("lines.$i.product_id") is-invalid @enderror">
            @if ($pid)<option value="{{ $pid }}" selected>{{ ($p = \App\Models\Product::find($pid)) ? $p->sku . ' — ' . $p->name : $pid }}</option>@else<option value="">Scan or type SKU, OEM no. or name…</option>@endif
        </select>
        @error("lines.$i.product_id")<span class="error">{{ $message }}</span>@enderror
        <div class="small muted mt-1" data-c-info></div>
    </div>
    <div><input type="number" step="any" min="0" name="lines[{{ $i }}][quantity]" value="{{ $l['quantity'] ?? 1 }}" class="input @error("lines.$i.quantity") is-invalid @enderror" aria-label="Quantity" data-c-qty>
        @error("lines.$i.quantity")<span class="error">{{ $message }}</span>@enderror</div>
    <div><input type="number" step="any" min="0" name="lines[{{ $i }}][unit_price]" value="{{ $l['unit_price'] ?? '' }}" class="input @error("lines.$i.unit_price") is-invalid @enderror" aria-label="Unit price" placeholder="List price" data-c-price>
        @error("lines.$i.unit_price")<span class="error">{{ $message }}</span>@enderror</div>
    <div><input type="number" step="any" min="0" max="100" name="lines[{{ $i }}][discount_percent]" value="{{ $l['discount_percent'] ?? '' }}" class="input" aria-label="Discount %" placeholder="0" data-c-disc></div>
    <div class="text-end strong counter-amount" data-c-amount>—</div>
    <div><button type="button" class="btn btn-ghost btn-sm" data-repeater-remove aria-label="Remove line"><x-icon name="x"/></button></div>
</div>
