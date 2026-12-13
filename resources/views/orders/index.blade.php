@extends('layouts.app')
@section('title', 'Sales orders')

@section('content')
    <div class="page-header">
        <div>
            <h1>Sales orders</h1>
            <p>From accepted quotation lines, or sold directly at the counter. Confirmed orders hold stock through reservations; what is not in stock is backordered and picked up automatically when goods arrive.</p>
        </div>
        <div class="header-actions">
            @can('orders.counter')<a href="{{ route('orders.counter.create') }}" class="btn btn-primary btn-sm"><x-icon name="plus"/> Counter sale</a>@endcan
            @if ($awaiting)<span class="badge badge-warning">{{ $awaiting }} awaiting credit approval</span>@endif
            @if ($backorders)<span class="badge badge-warning">{{ $backorders }} with backorders</span>@endif
        </div>
    </div>

    <div class="card">
        <form id="order-filters" class="filters-inline" data-auto-submit>
            <div class="form-group">
                <label class="label" for="flt_status">Status</label>
                <select id="flt_status" name="status">
                    <option value="open">Open</option>
                    <option value="backorders">With backorders</option>
                    <option value="all">All</option>
                    @foreach ($states as $v => $s)<option value="{{ $v }}">{{ $s['label'] }}</option>@endforeach
                </select>
            </div>
        </form>
        <div class="dt-wrap">
            <table class="table table-striped table-sm fs-sm" data-datatable data-ajax="{{ route('orders.data') }}" data-filter-form="#order-filters">
                <thead><tr>
                    <th data-data="number">Order</th>
                    <th data-data="customer" data-orderable="false">Customer</th>
                    <th data-data="date">Date</th>
                    <th data-data="required">Required</th>
                    <th data-data="total" data-class="text-end">Total (incl. VAT)</th>
                    <th data-data="status">Status</th>
                    <th data-data="fulfil">Fulfilment</th>
                    <th data-data="actions" data-orderable="false" data-searchable="false" data-class="text-end">Actions</th>
                </tr></thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
@endsection
