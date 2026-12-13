<div class="nowrap">
<details class="inline-pop inline-pop-wide d-inline-block"><summary class="btn btn-secondary btn-sm"><x-icon name="edit"/> eTIMS</summary>
    <form method="POST" action="{{ route('integrations.etims.items.update', $p) }}" class="inline-pop-body text-start" novalidate>@csrf @method('PUT')
        <div class="strong mb-1">{{ $p->sku }} · {{ \Illuminate\Support\Str::limit($p->name, 50) }}</div>
        <div class="form-grid">
            <div class="form-group span-2"><label class="label">KRA item classification <span class="req">*</span></label>
                <select name="etims_item_cls_cd" data-remote="{{ route('integrations.etims.classes') }}" required>
                    @if ($p->etims_item_cls_cd)<option value="{{ $p->etims_item_cls_cd }}" selected>{{ $p->etims_item_cls_cd }}{{ $clsName ? ' — ' . $clsName : '' }}</option>@else<option value="">Type to search (code or name)…</option>@endif
                </select></div>
            <div class="form-group"><label class="label">Product type <span class="req">*</span></label>
                <select name="etims_item_ty_cd">@foreach ($o['types'] as $k => $l)<option value="{{ $k }}" @selected(($p->etims_item_ty_cd ?: ($p->product_type === 'service' ? '3' : '2')) == $k)>{{ $k }} — {{ $l }}</option>@endforeach</select></div>
            <div class="form-group"><label class="label">Country of origin <span class="req">*</span></label>
                <select name="etims_origin" data-search>@foreach ($o['nations'] as $k => $l)<option value="{{ $k }}" @selected(($p->etims_origin ?: 'KE') === $k)>{{ $k }} — {{ $l }}</option>@endforeach</select></div>
            <div class="form-group"><label class="label">Packaging unit <span class="req">*</span></label>
                <select name="etims_pkg_unit" data-search>@foreach ($o['pkg'] as $k => $l)<option value="{{ $k }}" @selected(($p->etims_pkg_unit ?: 'NT') === $k)>{{ $k }} — {{ $l }}</option>@endforeach</select></div>
            <div class="form-group"><label class="label">Quantity unit <span class="req">*</span></label>
                <select name="etims_qty_unit" data-search>@foreach ($o['qty'] as $k => $l)<option value="{{ $k }}" @selected(($p->etims_qty_unit ?: 'U') === $k)>{{ $k }} — {{ $l }}</option>@endforeach</select></div>
        </div>
        <p class="hint">Tax type comes from the product's tax class ({{ $p->taxClass?->etims_code ?: 'B' }}). Changing units after registration re-sends the item; the KRA item code stays the same.</p>
        <input type="hidden" name="register" value="0"><label class="check small"><input type="checkbox" name="register" value="1" checked> Register with KRA after saving</label>
        <button class="btn btn-primary btn-sm mt-1"><x-icon name="check"/> Save</button>
    </form></details>
<form method="POST" action="{{ route('integrations.etims.items.register', $p) }}" class="d-inline" data-loading>@csrf<button class="btn btn-secondary btn-sm" data-loading-text="…" title="Register / re-send to KRA"><x-icon name="upload"/></button></form>
</div>
