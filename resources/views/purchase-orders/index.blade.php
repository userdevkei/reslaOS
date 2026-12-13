@extends('layouts.app')
@section('title', 'Purchase orders')

@section('content')
    <div class="page-header">
        <div>
            <h1>Purchase orders (LPOs)</h1>
            <p>Raise, approve and track LPOs. Stock increases only when goods are received against them.</p>
        </div>
        <div class="header-actions">
            @if ($awaiting)<span class="badge badge-warning">{{ $awaiting }} awaiting approval</span>@endif
            @can('purchase_orders.create')
                <a href="{{ route('purchase-orders.create') }}" class="btn btn-primary"><x-icon name="plus"/> New LPO</a>
            @endcan
        </div>
    </div>

    <div class="card">
        <form id="po-filters" class="filters-inline" data-auto-submit>
            <div class="form-group">
                <label class="label" for="flt_status">Status</label>
                <select id="flt_status" name="status">
                    <option value="open">Open</option>
                    <option value="">All</option>
                    @foreach (\App\Models\PurchaseOrder::STATUSES as $value => [$label])
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label class="label" for="flt_supplier">Supplier</label>
                <select id="flt_supplier" name="supplier" data-search>
                    <option value="">All suppliers</option>
                    @foreach ($suppliers as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                </select>
            </div>
        </form>
        <div class="dt-wrap">
            <table class="table table-striped table-sm fs-sm" data-datatable data-ajax="{{ route('purchase-orders.data') }}" data-filter-form="#po-filters">
                <thead>
                    <tr>
                        <th data-data="number">LPO</th>
                        <th data-data="supplier">Supplier</th>
                        <th data-data="date">Date</th>
                        <th data-data="expected">Expected</th>
                        <th data-data="total" data-class="text-end">Total</th>
                        <th data-data="status">Status</th>
                        <th data-data="actions" data-orderable="false" data-searchable="false" data-class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
@endsection
