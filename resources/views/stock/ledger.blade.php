@extends('layouts.app')
@section('title', 'Stock ledger')

@section('content')
    <div class="page-header">
        <div>
            <h1>Stock ledger</h1>
            <p>Every receipt, issue, transfer, adjustment and count — append-only and hash-chained (M005). Nothing here can be edited or deleted.</p>
        </div>
        <div class="header-actions">
            @can('stock.export')
                <a href="{{ route('stock.export', 'ledger') }}" class="btn btn-secondary" data-export-link data-export-table="#ledger-table"><x-icon name="download"/> Export</a>
            @endcan
        </div>
    </div>

    <div class="card">
        <form id="ledger-filters" class="filters-inline" data-auto-submit>
            <div class="form-group">
                <label class="label" for="flt_product">Product</label>
                <select id="flt_product" name="product" data-remote="{{ route('products.search') }}">
                    @if ($product)<option value="{{ $product->id }}" selected>{{ $product->sku }} — {{ $product->name }}</option>@endif
                    <option value="">All products</option>
                </select>
            </div>
            <div class="form-group">
                <label class="label" for="flt_wh">Warehouse</label>
                <select id="flt_wh" name="warehouse">
                    <option value="">All warehouses</option>
                    @foreach ($warehouses as $w)<option value="{{ $w->id }}">{{ $w->code }}</option>@endforeach
                </select>
            </div>
            <div class="form-group">
                <label class="label" for="flt_type">Movement</label>
                <select id="flt_type" name="type">
                    <option value="">All movements</option>
                    @foreach ($moveTypes as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
                </select>
            </div>
            <div class="form-group"><label class="label" for="flt_from">From</label><input id="flt_from" type="date" name="from" class="input"></div>
            <div class="form-group"><label class="label" for="flt_to">To</label><input id="flt_to" type="date" name="to" class="input"></div>
            <div class="form-group">
                <label class="label" for="flt_holds">Reservations</label>
                <select id="flt_holds" name="include_holds">
                    <option value="0">Hide reserve/release</option>
                    <option value="1">Show reserve/release</option>
                </select>
            </div>
        </form>
        <div class="dt-wrap">
            <table id="ledger-table" class="table table-striped table-sm fs-sm" data-datatable data-ajax="{{ route('stock.ledger.data') }}" data-filter-form="#ledger-filters" data-order='[[0,"desc"]]'>
                <thead>
                    <tr>
                        <th data-data="seq">Seq</th>
                        <th data-data="date">Date</th>
                        <th data-data="type">Movement</th>
                        <th data-data="product">Product</th>
                        <th data-data="where" data-orderable="false">Where / state</th>
                        <th data-data="quantity" data-class="text-end">Qty</th>
                        <th data-data="cost" data-orderable="false" data-class="text-end">Unit cost</th>
                        <th data-data="value" data-class="text-end">Value</th>
                        <th data-data="balance" data-orderable="false" data-class="text-end">Balance</th>
                        <th data-data="reference" data-orderable="false">Reference / by</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
@endsection
