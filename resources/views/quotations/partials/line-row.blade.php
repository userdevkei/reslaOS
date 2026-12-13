{{-- One editable quotation line. $i = index or "__i__", $l = array|QuotationLine|null --}}
@php
    $l = $l ?? [];
    $get = fn ($k) => is_array($l) ? ($l[$k] ?? null) : $l->{$k};
    $productId = $get('product_id');
    $label = is_array($l) ? ($l['product_label'] ?? null) : ($l->product ? $l->product->sku . ' — ' . $l->product->name : null);
    $altNo = is_array($l) ? ($l['alternative_of'] ?? null) : ($l->alternative_of_id ? optional($l->alternativeOf)->line_no : null);
    $unit  = is_array($l) ? ($l['unit_price'] ?? null) : ($l->price_source === 'manual' || (float) $l->unit_price !== (float) $l->reference_price ? (float) $l->unit_price : null);
@endphp
<div class="repeater-row line-row q-line" data-repeater-row data-quote-line>
    <div>
        <select name="lines[{{ $i }}][product_id]" data-remote="{{ route('products.search') }}" data-placeholder="SKU, OEM no. or name…" aria-label="Product" class="@error("lines.$i.product_id") is-invalid @enderror">
            @if ($productId)<option value="{{ $productId }}" selected>{{ $label ?? $productId }}</option>@else<option value="">SKU, OEM no. or name…</option>@endif
        </select>
        @error("lines.$i.product_id")<span class="error">{{ $message }}</span>@enderror
        <input type="text" name="lines[{{ $i }}][description]" value="{{ $get('description') }}" maxlength="255" class="input q-note" placeholder="Note printed under this line (optional)" aria-label="Description">
        <div class="line-info small muted" data-line-info>
            @if (! is_array($l) && $l->product_id)
                {{ $l->price_source === 'manual' ? 'No list price' : 'Ref ' . number_format((float) $l->reference_price, 2) }}
                @if ($l->floor_price !== null) · floor {{ number_format((float) $l->floor_price, 2) }}@endif
                · {{ \App\Services\Stock\Qty::show($l->available_at_quote) }} in stock
                @if ($l->below_floor)<span class="badge badge-danger">Below floor</span>@endif
            @endif
        </div>
    </div>
    <div>
        <input type="number" step="any" min="0" name="lines[{{ $i }}][quantity]" value="{{ $get('quantity') !== null ? (float) $get('quantity') : '' }}" class="input @error("lines.$i.quantity") is-invalid @enderror" aria-label="Quantity" placeholder="Qty" data-q-qty>
        @error("lines.$i.quantity")<span class="error">{{ $message }}</span>@enderror
    </div>
    <div>
        <input type="number" step="any" min="0" name="lines[{{ $i }}][unit_price]" value="{{ $unit !== null ? $unit : '' }}" class="input @error("lines.$i.unit_price") is-invalid @enderror" aria-label="Unit price"
               placeholder="{{ ! is_array($l) && $l->reference_price ? number_format((float) $l->reference_price, 2, '.', '') : 'List price' }}" data-q-price>
        @error("lines.$i.unit_price")<span class="error">{{ $message }}</span>@enderror
    </div>
    <input type="number" step="any" min="0" max="100" name="lines[{{ $i }}][discount_percent]" value="{{ $get('discount_percent') !== null && (float) $get('discount_percent') ? (float) $get('discount_percent') : '' }}" class="input" aria-label="Discount %" placeholder="0">
    <div>
        <input type="text" name="lines[{{ $i }}][lead_time]" value="{{ $get('lead_time') }}" maxlength="60" class="input" aria-label="Lead time" placeholder="Auto" data-q-lead>
        @php $vu = $get('valid_until'); $vu = $vu instanceof \DateTimeInterface ? $vu->format('Y-m-d') : $vu; @endphp
        <input type="date" name="lines[{{ $i }}][valid_until]" value="{{ $vu }}" class="input input-sm mt-1 @error("lines.$i.valid_until") is-invalid @enderror"
               aria-label="Line valid until" title="Valid until (blank = the quotation's validity). Use for parts whose price or supply ends sooner.">
        @error("lines.$i.valid_until")<span class="error">{{ $message }}</span>@enderror
    </div>
    <div>
        <input type="number" step="1" min="1" name="lines[{{ $i }}][alternative_of]" value="{{ $altNo }}" class="input" aria-label="Alternative to line" placeholder="—" title="Offer this line as an alternative to line no.">
        @error("lines.$i.alternative_of")<span class="error">{{ $message }}</span>@enderror
    </div>
    <div class="q-total mono" data-q-total aria-label="Line total">—</div>
    <button type="button" class="btn btn-ghost-danger btn-sm" data-repeater-remove aria-label="Remove line"><x-icon name="trash"/></button>
</div>
