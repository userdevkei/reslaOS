@extends('layouts.app')
@section('title', 'Stock on hand')

@section('content')
    <div class="page-header">
        <div>
            <h1>Stock on hand</h1>
            <p>Live quantities by state. Available = what can be sold; reserved, quarantine/damaged and in-transit stock cannot.</p>
        </div>
        <div class="header-actions">
            <a href="{{ route('stock.ledger') }}" class="btn btn-secondary btn-sm"><x-icon name="activity"/> Stock ledger</a>
            <a href="{{ route('stock-holds.index') }}" class="btn btn-secondary btn-sm"><x-icon name="lock"/> On hold</a>
            @can('stock.export')
                <a href="{{ route('stock.export', 'on-hand') }}" class="btn btn-secondary" data-export-link data-export-table="#stock-table"><x-icon name="download"/> Export</a>
            @endcan
        </div>
    </div>

    <div class="card">
        <form id="stock-filters" class="filters-inline" data-auto-submit>
            <div class="form-group">
                <label class="label" for="flt_wh">Warehouse</label>
                <select id="flt_wh" name="warehouse">
                    <option value="">All warehouses</option>
                    @foreach ($warehouses as $w)<option value="{{ $w->id }}">{{ $w->code }} — {{ $w->name }}</option>@endforeach
                </select>
            </div>
            <div class="form-group">
                <label class="label" for="flt_cat">Category</label>
                <select id="flt_cat" name="category" data-search>
                    <option value="">All categories</option>
                    @foreach ($categories as $id => $path)<option value="{{ $id }}">{{ $path }}</option>@endforeach
                </select>
            </div>
            <div class="form-group">
                <label class="label" for="flt_show">Show</label>
                <select id="flt_show" name="show">
                    <option value="in_stock">Products with stock</option>
                    <option value="low">At or below reorder level</option>
                    <option value="negative">Negative balances</option>
                    <option value="all">All stock products</option>
                </select>
            </div>
        </form>
        <div class="dt-wrap">
            <table id="stock-table" class="table table-striped table-sm fs-sm" data-datatable data-ajax="{{ route('stock.data') }}" data-filter-form="#stock-filters">
                <thead>
                    <tr>
                        <th data-data="product">Product</th>
                        <th data-data="category" data-orderable="false">Category</th>
                        <th data-data="available" data-class="text-end">Available</th>
                        <th data-data="reserved" data-class="text-end">Reserved</th>
                        <th data-data="blocked" data-class="text-end">Quarantine / damaged</th>
                        <th data-data="transit" data-class="text-end">In transit</th>
                        <th data-data="total" data-class="text-end">Total</th>
                        <th data-data="avg_cost" data-orderable="false" data-class="text-end">Avg cost</th>
                        <th data-data="value" data-orderable="false" data-class="text-end">Value (KES)</th>
                        <th data-data="actions" data-orderable="false" data-searchable="false" data-class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
@endsection
