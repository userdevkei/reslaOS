@extends('layouts.app')
@section('title', $list->name)

@section('content')
    @php $canManage = auth()->user()->can('pricing.manage'); @endphp
    <div class="page-header">
        <div>
            <a href="{{ route('pricing.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to pricing</a>
            <h1>{{ $list->name }} <span class="mono muted">{{ $list->code }}</span> @if ($list->is_default)<span class="badge badge-info">Default</span>@endif</h1>
            <p>{{ $types[$list->type] ?? $list->type }} · {{ $list->branch?->name ?? 'All branches' }} · prices {{ $list->prices_include_vat ? 'include' : 'exclude' }} VAT</p>
        </div>
        <div class="header-actions">
            <a href="{{ route('pricing.template', $list) }}" class="btn btn-secondary btn-sm"><x-icon name="download"/> Excel template</a>
        @if ($canManage)
                <details class="inline-pop">
                    <summary class="btn btn-secondary btn-sm">Adjust all prices</summary>
                    <form method="POST" action="{{ route('pricing.adjust', $list) }}" class="inline-pop-body stack-sm" data-confirm="Change every price on {{ $list->code }}?" data-confirm-button="Apply">
                        @csrf
                        <input type="number" name="percent" step="0.01" class="input" placeholder="% (e.g. 5 or -3)" required aria-label="Percent">
                        <input type="text" name="reason" class="input" maxlength="255" required placeholder="Reason (e.g. supplier increase)" aria-label="Reason">
                        <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                    </form>
                </details>
        @endif
        </div>
    </div>

    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif

    <div class="product-layout">
        <div class="stack">
            @if ($canManage)
                <form method="POST" action="{{ route('pricing.items.store', $list) }}" class="card" id="item-form" data-loading novalidate>
                    @csrf
                    <div class="card-header"><h2 class="card-title">Set a price</h2><span class="muted small">Same product + quantity + start date replaces the existing price</span></div>
                    <div class="card-body">
                        <div class="form-grid">
                            <div class="form-group span-2">
                                <label class="label" for="pi_product">Product <span class="req">*</span></label>
                                <select id="pi_product" name="product_id" data-remote="{{ route('products.search') }}" data-placeholder="SKU, OEM no. or name…"><option value="">SKU, OEM no. or name…</option></select>
                                @error('product_id')<span class="error">{{ $message }}</span>@enderror
                            </div>
                            @include('partials.forms.field', ['name' => 'price', 'label' => 'Price (KES, ' . ($list->prices_include_vat ? 'incl.' : 'excl.') . ' VAT)', 'type' => 'number', 'step' => '0.01', 'required' => true])
                            @include('partials.forms.field', ['name' => 'min_quantity', 'label' => 'From quantity', 'type' => 'number', 'step' => 'any', 'value' => 1, 'hint' => 'Quantity break: this price applies from this many units.'])
                            @include('partials.forms.field', ['name' => 'valid_from', 'label' => 'Valid from', 'type' => 'date'])
                            @include('partials.forms.field', ['name' => 'valid_to', 'label' => 'Valid to', 'type' => 'date'])
                        </div>
                    </div>
                    <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm"><x-icon name="check"/> Save price</button></div>
                </form>
            @endif

            @if ($canManage)
                <form method="POST" action="{{ route('pricing.import', $list) }}" enctype="multipart/form-data" class="card" data-loading novalidate>
                    @csrf
                    <div class="card-header"><h2 class="card-title"><x-icon name="upload"/> Upload prices from Excel</h2>
                        <a href="{{ route('pricing.template', $list) }}" class="btn btn-ghost btn-sm"><x-icon name="download"/> Template with all active products</a></div>
                    <div class="card-body">
                        <p class="muted small">Fill <strong>new_price</strong> for the products to add or change (blank rows are left alone). Add rows for quantity breaks; use valid_from to schedule a change. The whole file is rejected if any row is wrong.</p>
                        <div class="form-grid">
                            <div class="form-group">
                                <label class="label" for="pl_file">Filled template <span class="req">*</span></label>
                                <input id="pl_file" type="file" name="file" class="input @error('file') is-invalid @enderror" accept=".xlsx,.xls,.csv">
                            </div>
                            <div class="form-group"><span class="label">&nbsp;</span><label class="check small"><input type="checkbox" name="check_only" value="1" checked> Check only (don't save yet)</label></div>
                        </div>
                    </div>
                    <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm" data-loading-text="Uploading…"><x-icon name="upload"/> Upload</button></div>
                </form>
            @endif

            <div class="card">
                <form id="item-filters" class="filters-inline" data-auto-submit>
                    <div class="form-group">
                        <label class="label" for="flt_when">Show</label>
                        <select id="flt_when" name="when"><option value="current">Valid today</option><option value="">All, incl. past and future</option></select>
                    </div>
                </form>
                <div class="dt-wrap">
                    <table class="table table-striped table-sm fs-sm" data-datatable data-ajax="{{ route('pricing.items', $list) }}" data-filter-form="#item-filters">
                        <thead><tr>
                            <th data-data="product" data-orderable="false">Product</th>
                            <th data-data="qty" data-class="text-end">From qty</th>
                            <th data-data="price" data-class="text-end">Price</th>
                            <th data-data="margin" data-orderable="false" data-class="text-end">Margin</th>
                            <th data-data="valid">Valid</th>
                            <th data-data="actions" data-orderable="false" data-searchable="false" data-class="text-end">Actions</th>
                        </tr></thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>

        <aside class="stack">
            <form method="POST" action="{{ route('pricing.update', $list) }}" class="card" data-loading novalidate>
                @csrf @method('PUT')
                <div class="card-header"><h2 class="card-title">List settings</h2></div>
                <div class="card-body stack-sm">
                    @include('partials.forms.field', ['name' => 'code', 'label' => 'Code', 'value' => $list->code, 'required' => true, 'maxlength' => 20, 'disabled' => ! $canManage])
                    @include('partials.forms.field', ['name' => 'name', 'label' => 'Name', 'value' => $list->name, 'required' => true, 'maxlength' => 120, 'disabled' => ! $canManage])
                    @include('partials.forms.select', ['name' => 'type', 'label' => 'Type', 'options' => $types, 'value' => $list->type, 'required' => true, 'disabled' => ! $canManage])
                    @include('partials.forms.select', ['name' => 'branch_id', 'label' => 'Branch', 'options' => $branches, 'value' => $list->branch_id, 'empty' => 'All branches', 'disabled' => ! $canManage])
                    @include('partials.forms.switch', ['name' => 'prices_include_vat', 'label' => 'Prices include VAT', 'checked' => $list->prices_include_vat, 'disabled' => ! $canManage])
                    @include('partials.forms.switch', ['name' => 'is_default', 'label' => 'Default list', 'checked' => $list->is_default, 'disabled' => ! $canManage])
                    @include('partials.forms.switch', ['name' => 'is_active', 'label' => 'Active', 'checked' => $list->is_active, 'disabled' => ! $canManage])
                    @include('partials.forms.field', ['name' => 'notes', 'label' => 'Notes', 'value' => $list->notes, 'maxlength' => 255, 'disabled' => ! $canManage])
                </div>
                @if ($canManage)<div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm">Save</button></div>@endif
            </form>
        </aside>
    </div>
@endsection

@push('scripts')
<script>
    // "Edit" on a row loads it into the Set-a-price form.
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-edit-item]');
        if (!btn) return;
        var d = JSON.parse(btn.getAttribute('data-edit-item')), form = document.getElementById('item-form');
        if (!form) return;
        var sel = form.querySelector('select[name="product_id"]');
        var ch = sel && window.RESLA && RESLA.choices(sel);
        if (ch) { ch.setChoices([{value: d.product_id, label: d.label, selected: true}], 'value', 'label', true); }
        else if (sel) { sel.innerHTML = ''; sel.add(new Option(d.label, d.product_id, true, true)); }
        ['price', 'min_quantity', 'valid_from', 'valid_to'].forEach(function (k) { var i = form.querySelector('[name="' + k + '"]'); if (i) i.value = d[k] ?? ''; });
        form.scrollIntoView({behavior: 'smooth', block: 'start'});
        form.querySelector('[name="price"]').focus();
    });
</script>
@endpush
