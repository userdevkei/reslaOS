@extends('layouts.app')
@section('title', 'eTIMS items')

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('integrations.edit', 'etims') }}" class="back-link"><x-icon name="arrow-left"/> KRA eTIMS</a>
            <h1>eTIMS items</h1>
            <p>Each product must carry a KRA item classification, product type, origin and units, and be registered with KRA (saveItem) before it can appear on a signed invoice. Environment: <strong>{{ ucfirst($env) }}</strong>.</p>
        </div>
        <div class="header-actions">
            <form method="POST" action="{{ route('integrations.etims.items.register-all') }}" data-loading data-confirm="Register up to 100 classified products with KRA on every {{ $env }} device?" data-confirm-button="Register" data-confirm-tone="primary">@csrf
                <button class="btn btn-primary btn-sm" data-loading-text="Registering…"><x-icon name="upload"/> Register all ready</button></form>
        </div>
    </div>

    <div class="kpi-grid mb-3">
        <div class="kpi"><span class="kpi-label">Products registered</span><span class="kpi-value">{{ number_format($counts['registered']) }}</span><span class="kpi-meta">on at least one {{ $env }} device</span></div>
        <div class="kpi {{ $counts['unclassified'] ? 'kpi-warn' : '' }}"><span class="kpi-label">Active products without classification</span><span class="kpi-value">{{ number_format($counts['unclassified']) }}</span><span class="kpi-meta">connector defaults are used for these</span></div>
        <div class="kpi {{ $counts['codes'] ? '' : 'kpi-warn' }}"><span class="kpi-label">KRA code lists</span><span class="kpi-value">{{ number_format($counts['codes']) }}</span>
            <span class="kpi-meta">{{ ($s = $syncs['codes'] ?? null)?->synced_at ? 'synced ' . $s->synced_at->diffForHumans() : 'not synced — built-in lists in use' }}</span></div>
        <div class="kpi {{ $counts['classes'] ? '' : 'kpi-warn' }}"><span class="kpi-label">Item classifications</span><span class="kpi-value">{{ number_format($counts['classes']) }}</span>
            <span class="kpi-meta">{{ ($s = $syncs['item_classes'] ?? null)?->synced_at ? 'synced ' . $s->synced_at->diffForHumans() : 'not synced' }}</span></div>
    </div>

    <div class="card mb-3">
        <div class="card-header"><h2 class="card-title">KRA reference data</h2>
            <div class="d-flex gap-1">
                <form method="POST" action="{{ route('integrations.etims.sync.codes') }}" data-loading>@csrf<button class="btn btn-secondary btn-sm" data-loading-text="Syncing…"><x-icon name="refresh"/> Sync code lists</button></form>
                <form method="POST" action="{{ route('integrations.etims.sync.classes') }}" data-loading>@csrf<button class="btn btn-secondary btn-sm" data-loading-text="Syncing…"><x-icon name="refresh"/> Sync item classifications</button></form>
            </div>
        </div>
        <div class="card-body small muted">
            Code lists (tax types, units, packaging, countries, payment methods, credit note reasons) and item classifications come from KRA (selectCodeList / selectItemClsList) through the first initialised device.
            Only changes since the last sync are fetched. @foreach ($syncs as $s)@if ($s->last_error)<div class="text-danger">{{ $s->kind }}: {{ $s->last_error }}</div>@endif @endforeach
            @if ($devices->filter->isReady()->isEmpty())<div class="text-danger mt-1">No initialised {{ $env }} device — initialise one on the KRA eTIMS page first.</div>@endif
        </div>
    </div>

    <div class="card">
        <form id="etims-item-filters" class="filters-inline">
            <div class="form-group"><label class="label" for="state">Show</label>
                <select id="state" name="state"><option value="">All active products</option><option value="unclassified">No classification</option><option value="unregistered">Not registered</option><option value="registered">Registered</option><option value="errors">Registration errors</option></select></div>
        </form>
        <div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable data-ajax="{{ route('integrations.etims.items.data') }}" data-filter-form="#etims-item-filters">
            <thead><tr><th data-data="product">Product</th><th data-data="class">KRA classification</th><th data-data="attrs" data-orderable="false">Type · origin · units · tax</th><th data-data="kra" data-orderable="false">KRA item code</th><th data-data="actions" data-orderable="false" data-searchable="false" data-class="text-end"></th></tr></thead>
            <tbody></tbody>
        </table></div>
    </div>
@endsection
