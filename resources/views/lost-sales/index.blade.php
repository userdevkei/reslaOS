@extends('layouts.app')
@section('title', 'Lost sales')

@section('content')
    <div class="page-header">
        <div>
            <h1>Lost sales</h1>
            <p>Demand we could not serve — record it in seconds at the counter or on the phone. Quotation lines the customer did not take are added automatically.</p>
        </div>
        <div class="header-actions">
            <span class="badge">This week: {{ $week->n ?? 0 }} · KES {{ number_format((float) ($week->v ?? 0), 0) }}</span>
            <a href="{{ route('lost-sales.report') }}" class="btn btn-secondary btn-sm"><x-icon name="activity"/> Report</a>
        </div>
    </div>

    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif

    @can('lost_sales.capture')
        <form method="POST" action="{{ route('lost-sales.store') }}" class="card" data-loading novalidate autocomplete="off">
            @csrf
            <div class="card-header"><h2 class="card-title"><x-icon name="plus"/> Record a lost sale</h2></div>
            <div class="card-body">
                <div class="form-grid">
                    <div class="form-group span-2">
                        <label class="label" for="ls_product">Product (if in the catalogue)</label>
                        <select id="ls_product" name="product_id" data-remote="{{ route('products.search') }}" data-placeholder="SKU, OEM no. or name…"><option value="">SKU, OEM no. or name…</option></select>
                        @error('product_id')<span class="error">{{ $message }}</span>@enderror
                    </div>
                    @include('partials.forms.field', ['name' => 'part_number', 'label' => 'Part no. asked for', 'maxlength' => 60, 'hint' => 'When the part is not in the catalogue.'])
                    @include('partials.forms.field', ['name' => 'description', 'label' => 'Description', 'maxlength' => 255])
                    @include('partials.forms.field', ['name' => 'quantity', 'label' => 'Quantity', 'type' => 'number', 'value' => 1, 'required' => true])
                    @include('partials.forms.select', ['name' => 'reason', 'label' => 'Why we lost it', 'options' => collect($reasons)->except(['customer_declined', 'quote_expired'])->all(), 'required' => true, 'value' => 'out_of_stock'])
                    @include('partials.forms.select', ['name' => 'source', 'label' => 'Where', 'options' => collect($sources)->except(['quotation', 'order'])->all(), 'value' => 'counter', 'required' => true])
                    @include('partials.forms.select', ['name' => 'branch_id', 'label' => 'Branch', 'options' => $branches, 'empty' => 'Not set'])
                    @include('partials.forms.field', ['name' => 'contact_name', 'label' => 'Customer name', 'maxlength' => 150])
                    @include('partials.forms.field', ['name' => 'phone', 'label' => 'Phone', 'type' => 'tel'])
                    @include('partials.forms.select', ['name' => 'vehicle_model_id', 'label' => 'Vehicle', 'options' => $models, 'empty' => 'Not specified'])
                    @include('partials.forms.field', ['name' => 'our_price', 'label' => 'Our price (KES / unit)', 'type' => 'number', 'step' => '0.01'])
                    @include('partials.forms.field', ['name' => 'competitor', 'label' => 'Competitor', 'maxlength' => 120, 'showIf' => 'reason:price_too_high|competitor'])
                    @include('partials.forms.field', ['name' => 'competitor_price', 'label' => 'Competitor price (KES / unit)', 'type' => 'number', 'step' => '0.01'])
                    @include('partials.forms.field', ['name' => 'lead_time_days', 'label' => 'Lead time we offered (days)', 'type' => 'number', 'step' => '1'])
                    @include('partials.forms.switch', ['name' => 'follow_up', 'label' => 'Customer agreed to be contacted when it is in stock',
                        'hint' => 'Recorded as their service consent on the channel below (Data Protection Act).'])
                    @include('partials.forms.select', ['name' => 'follow_up_channel', 'label' => 'Contact them by', 'value' => 'call',
                        'options' => ['call' => 'Phone call', 'sms' => 'SMS', 'whatsapp' => 'WhatsApp', 'email' => 'Email']])
                </div>
            </div>
            <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm"><x-icon name="check"/> Record</button></div>
        </form>
    @endcan

    <div class="card">
        <form id="ls-filters" class="filters-inline" data-auto-submit>
            @if (request('product'))<input type="hidden" name="product_id" value="{{ request('product') }}"><span class="badge">Filtered to one product · <a href="{{ route('lost-sales.index') }}">clear</a></span>@endif
            <div class="form-group"><label class="label" for="flt_reason">Reason</label>
                <select id="flt_reason" name="reason"><option value="">All</option>@foreach ($reasons as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></div>
            <div class="form-group"><label class="label" for="flt_status">Status</label>
                <select id="flt_status" name="status"><option value="">All</option>@foreach (['open', 'notified', 'recovered', 'closed'] as $v)<option value="{{ $v }}">{{ ucfirst($v) }}</option>@endforeach</select></div>
            <div class="form-group"><label class="label" for="flt_branch">Branch</label>
                <select id="flt_branch" name="branch_id"><option value="">All</option>@foreach ($branches as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></div>
        </form>
        <div class="dt-wrap">
            <table class="table table-striped table-sm fs-sm" data-datatable data-ajax="{{ route('lost-sales.data') }}" data-filter-form="#ls-filters">
                <thead><tr>
                    <th data-data="when">When</th><th data-data="item" data-orderable="false">Item</th><th data-data="customer" data-orderable="false">Customer</th>
                    <th data-data="reason">Reason</th><th data-data="value" data-class="text-end">Value (KES)</th><th data-data="status">Status</th>
                    <th data-data="actions" data-orderable="false" data-searchable="false" data-class="text-end"></th>
                </tr></thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
@endsection
