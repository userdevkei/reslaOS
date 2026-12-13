{{-- Editable line. $doc, $i (index | "__i__"), $l (array|StockDocumentLine|[]), $bins, $toBins --}}
@php
    $l     = $l ?? [];
    $get   = fn ($k) => is_array($l) ? ($l[$k] ?? null) : $l->{$k};
    $pid   = $get('product_id');
    $label = is_array($l) ? ($l['product_label'] ?? null) : ($l->product ? $l->product->sku . ' — ' . $l->product->name : null);
    $type  = $doc->type;
    $fromPo = $type === 'receipt' && $doc->purchase_order_id;
    $states = config('inventory.stock_states');
    $mode  = $get('mode') ?? ($type === 'adjustment' && ! is_array($l) ? ($l->from_state ? 'status' : ((float) $l->quantity < 0 ? 'decrease' : 'increase')) : 'increase');
    $qty   = $get('quantity');
    $qty   = $qty === null || $qty === '' ? '' : abs((float) $qty);
    $err   = fn ($f) => $errors->first("lines.$i.$f");
@endphp
<div class="repeater-row line-row line-{{ $type }}" data-repeater-row>
    {{-- Product --}}
    <div>
        @if ($fromPo)
            <input type="hidden" name="lines[{{ $i }}][product_id]" value="{{ $pid }}">
            <input type="hidden" name="lines[{{ $i }}][purchase_order_line_id]" value="{{ $get('purchase_order_line_id') }}">
            <div class="strong small">{{ $label }}</div>
            @php $poLine = ! is_array($l) ? $l->poLine : null; @endphp
            @if ($poLine)
                <div class="muted small">Ordered {{ \App\Services\Stock\Qty::show($poLine->quantity) }} · received {{ \App\Services\Stock\Qty::show($poLine->quantity_received) }} · <strong>outstanding {{ \App\Services\Stock\Qty::show($poLine->outstanding()) }}</strong></div>
            @endif
        @else
            <select name="lines[{{ $i }}][product_id]" data-remote="{{ route('products.search') }}" data-placeholder="SKU, OEM no. or name…" aria-label="Product">
                @if ($pid)<option value="{{ $pid }}" selected>{{ $label ?? $pid }}</option>@else<option value="">SKU, OEM no. or name…</option>@endif
            </select>
        @endif
        @if ($err('product_id'))<span class="error">{{ $err('product_id') }}</span>@endif
    </div>

    @if ($type === 'adjustment')
        <div>
            <select name="lines[{{ $i }}][mode]" aria-label="Change">
                <option value="increase" @selected($mode === 'increase')>Increase</option>
                <option value="decrease" @selected($mode === 'decrease')>Decrease</option>
                <option value="status" @selected($mode === 'status')>Change status</option>
            </select>
            <div data-show-if="lines[{{ $i }}][mode]:status" @if ($mode !== 'status') hidden @endif class="mt-1">
                <select name="lines[{{ $i }}][from_state]" aria-label="From status">
                    @foreach ($states as $k => $s)@continue($k === 'reserved')<option value="{{ $k }}" @selected($get('from_state') === $k)>From: {{ $s }}</option>@endforeach
                </select>
            </div>
            @if ($err('mode') || $err('from_state'))<span class="error">{{ $err('mode') ?: $err('from_state') }}</span>@endif
        </div>
        <div>
            <select name="lines[{{ $i }}][state]" aria-label="Status">
                @foreach ($states as $k => $s)@continue($k === 'reserved')<option value="{{ $k }}" @selected(($get('state') ?? 'available') === $k)>{{ $s }}</option>@endforeach
            </select>
            @if ($err('state'))<span class="error">{{ $err('state') }}</span>@endif
        </div>
    @endif

    {{-- Bin --}}
    <div>
        @if ($bins->isNotEmpty())
            <select name="lines[{{ $i }}][bin_id]" aria-label="{{ $type === 'transfer' ? 'From bin' : 'Bin' }}" data-search>
                <option value="">{{ $doc->warehouse->uses_bins ? 'Bin…' : 'No bin' }}</option>
                @foreach ($bins as $id => $code)<option value="{{ $id }}" @selected($get('bin_id') === $id)>{{ $code }}</option>@endforeach
            </select>
        @else
            <span class="muted small">No bins</span>
        @endif
        @if ($err('bin_id'))<span class="error">{{ $err('bin_id') }}</span>@endif
    </div>

    <div>
        <input type="text" name="lines[{{ $i }}][lot]" value="{{ $get('lot') }}" maxlength="400" class="input" placeholder="Batch / serials" aria-label="Batch or serial numbers">
        @if ($err('lot'))<span class="error">{{ $err('lot') }}</span>@endif
    </div>

    <div>
        <input type="number" step="any" min="0" name="lines[{{ $i }}][quantity]" value="{{ $qty }}" class="input @if ($err('quantity')) is-invalid @endif" placeholder="Qty" aria-label="Quantity"
               @if ($fromPo && ! is_array($l) && $l->poLine) data-outstanding="{{ $l->poLine->outstanding() }}" @endif>
        @if ($err('quantity'))<span class="error">{{ $err('quantity') }}</span>@endif
    </div>

    @if (in_array($type, ['opening', 'receipt', 'adjustment'], true))
        <div @if ($type === 'adjustment') data-show-if="lines[{{ $i }}][mode]:increase" @if ($mode !== 'increase') hidden @endif @endif>
            <input type="number" step="any" min="0" name="lines[{{ $i }}][unit_cost]" value="{{ $get('unit_cost') !== null ? (float) $get('unit_cost') : '' }}" class="input @if ($err('unit_cost')) is-invalid @endif"
                   placeholder="{{ $type === 'adjustment' ? 'Avg cost' : 'Unit cost' }}" aria-label="Unit cost (KES)">
            @if ($err('unit_cost'))<span class="error">{{ $err('unit_cost') }}</span>@endif
        </div>
    @endif

    @if ($type === 'receipt')
        <select name="lines[{{ $i }}][state]" aria-label="Receive into">
            <option value="available" @selected(($get('state') ?? 'available') === 'available')>Available</option>
            <option value="quarantine" @selected($get('state') === 'quarantine')>Quarantine / inspect</option>
        </select>
    @endif

    @if ($type === 'transfer')
        <div>
            @if ($toBins->isNotEmpty())
                <select name="lines[{{ $i }}][to_bin_id]" aria-label="To bin" data-search>
                    <option value="">{{ $doc->toWarehouse->uses_bins ? 'To bin…' : 'No bin' }}</option>
                    @foreach ($toBins as $id => $code)<option value="{{ $id }}" @selected($get('to_bin_id') === $id)>{{ $code }}</option>@endforeach
                </select>
            @else
                <span class="muted small">No bins</span>
            @endif
            @if ($err('to_bin_id'))<span class="error">{{ $err('to_bin_id') }}</span>@endif
        </div>
    @endif

    <input type="text" name="lines[{{ $i }}][notes]" value="{{ $get('notes') }}" maxlength="255" class="input" placeholder="{{ $fromPo ? 'Note (required if more than outstanding)' : 'Note' }}" aria-label="Note">
    <button type="button" class="btn btn-ghost-danger btn-sm" data-repeater-remove aria-label="Remove line"><x-icon name="trash"/></button>
</div>
