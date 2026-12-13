@extends('layouts.app')
@section('title', 'Reservations')

@section('content')
    <div class="page-header">
        <div>
            <h1>Reservations</h1>
            <p>Stock held for quotes, orders, job cards and channel sales. Held stock is not available to anyone else; expired holds are released automatically.</p>
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert-error" role="alert"><x-icon name="alert"/><span>{{ implode(' ', array_unique($errors->all())) }}</span></div>
    @endif

    @can('stock.reserve')
        <details class="card collapsible" @if ($errors->any()) open @endif>
            <summary class="card-header"><h2 class="card-title"><x-icon name="plus"/> Reserve stock</h2></summary>
            <form method="POST" action="{{ route('stock.reservations.store') }}" class="card-body" data-loading novalidate>
                @csrf
                <div class="form-grid">
                    <div class="form-group">
                        <label class="label" for="r_product">Product <span class="req">*</span></label>
                        <select id="r_product" name="product_id" data-remote="{{ route('products.search') }}"><option value="">SKU, OEM no. or name…</option></select>
                    </div>
                    @include('partials.forms.select', ['name' => 'warehouse_id', 'label' => 'Warehouse', 'required' => true, 'empty' => 'Choose…', 'options' => $warehouses->mapWithKeys(fn ($w) => [$w->id => $w->code . ' — ' . $w->name])])
                    @include('partials.forms.field', ['name' => 'quantity', 'label' => 'Quantity', 'type' => 'number', 'required' => true])
                    @include('partials.forms.select', ['name' => 'source_type', 'label' => 'For', 'required' => true, 'value' => 'quotation', 'options' => collect($sources)->except('api')])
                    @include('partials.forms.field', ['name' => 'source_reference', 'label' => 'Quote / order / job card no.', 'maxlength' => 60])
                    @include('partials.forms.field', ['name' => 'customer_name', 'label' => 'Customer', 'maxlength' => 190])
                    @include('partials.forms.field', ['name' => 'expires_at', 'label' => 'Hold until', 'type' => 'datetime-local',
                        'hint' => 'Blank = ' . (config('inventory.reservation_default_hours') ? config('inventory.reservation_default_hours') . ' hours' : 'no expiry') . '.'])
                    @include('partials.forms.field', ['name' => 'notes', 'label' => 'Notes', 'maxlength' => 255])
                </div>
                <div class="form-actions mt-2"><button type="submit" class="btn btn-primary" data-loading-text="Reserving…"><x-icon name="check"/> Reserve</button></div>
            </form>
        </details>
    @endcan

    <div class="card">
        <form id="res-filters" class="filters-inline" data-auto-submit>
            <div class="form-group">
                <label class="label" for="flt_status">Status</label>
                <select id="flt_status" name="status">
                    @foreach (\App\Models\StockReservation::STATUSES as $value => [$label])<option value="{{ $value }}">{{ $label }}</option>@endforeach
                    <option value="all">All</option>
                </select>
            </div>
            <div class="form-group">
                <label class="label" for="flt_wh">Warehouse</label>
                <select id="flt_wh" name="warehouse">
                    <option value="">All warehouses</option>
                    @foreach ($warehouses as $w)<option value="{{ $w->id }}">{{ $w->code }}</option>@endforeach
                </select>
            </div>
        </form>
        <div class="dt-wrap">
            <table class="table table-striped table-sm fs-sm" data-datatable data-ajax="{{ route('stock.reservations.data') }}" data-filter-form="#res-filters">
                <thead>
                    <tr>
                        <th data-data="number">Reservation</th>
                        <th data-data="product" data-orderable="false">Product</th>
                        <th data-data="quantity">Quantity</th>
                        <th data-data="source" data-orderable="false">For</th>
                        <th data-data="expires">Expires</th>
                        <th data-data="status">Status</th>
                        <th data-data="actions" data-orderable="false" data-searchable="false" data-class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
@endsection
