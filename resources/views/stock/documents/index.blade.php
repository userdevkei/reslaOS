@extends('layouts.app')
@section('title', $cfg['plural'])

@section('content')
    <div class="page-header">
        <div>
            <h1>{{ $cfg['plural'] }}</h1>
            <p>{{ $cfg['description'] }}</p>
        </div>
        <div class="header-actions">
            @if ($awaiting)<span class="badge badge-warning">{{ $awaiting }} {{ $type === 'transfer' ? 'in transit' : 'awaiting approval' }}</span>@endif
            @if ($type === 'receipt')
                @can('purchase_orders.view')<a href="{{ route('purchase-orders.index', ['status' => 'approved']) }}" class="btn btn-secondary"><x-icon name="file-text"/> Approved LPOs</a>@endcan
                @can('stock.receive_without_po')<a href="{{ route('stock.documents.create', $type) }}" class="btn btn-primary"><x-icon name="plus"/> Receive without LPO</a>@endcan
            @elseif ($canCreate)
                <a href="{{ route('stock.documents.create', $type) }}" class="btn btn-primary"><x-icon name="plus"/> New {{ strtolower($cfg['short']) }}</a>
            @endif
        </div>
    </div>

    @include('stock.documents.partials.tabs', ['current' => $type])

    @if ($type === 'receipt')
        <div class="notice"><x-icon name="download"/><span>To receive against an LPO, open the approved LPO and choose <strong>Receive goods</strong> — the GRN is pre-filled with what is outstanding.</span></div>
    @endif
    @if ($type === 'opening' && ! config('inventory.opening_stock_enabled'))
        <div class="notice"><x-icon name="lock"/><span>Opening stock is closed (OPENING_STOCK_ENABLED=false). New stock comes from goods received, transfers and approved adjustments.</span></div>
    @endif

    <div class="card">
        <form id="doc-filters" class="filters-inline" data-auto-submit>
            <div class="form-group">
                <label class="label" for="flt_status">Status</label>
                <select id="flt_status" name="status">
                    <option value="open">Open</option>
                    <option value="">All</option>
                    @foreach (\App\Models\StockDocument::STATUSES as $value => [$label])<option value="{{ $value }}">{{ $label }}</option>@endforeach
                </select>
            </div>
            <div class="form-group">
                <label class="label" for="flt_wh">Warehouse</label>
                <select id="flt_wh" name="warehouse">
                    <option value="">All warehouses</option>
                    @foreach ($warehouses as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                </select>
            </div>
        </form>
        <div class="dt-wrap">
            <table class="table table-striped table-sm fs-sm" data-datatable data-ajax="{{ route('stock.documents.data', $type) }}" data-filter-form="#doc-filters">
                <thead>
                    <tr>
                        <th data-data="number">Number</th>
                        <th data-data="date">Date</th>
                        <th data-data="where" data-orderable="false">{{ $type === 'transfer' ? 'From → to' : ($type === 'receipt' ? 'Supplier' : 'Warehouse') }}</th>
                        <th data-data="value" data-class="text-end">Value (KES)</th>
                        <th data-data="status">Status</th>
                        <th data-data="by" data-orderable="false">Prepared by</th>
                        <th data-data="actions" data-orderable="false" data-searchable="false" data-class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
@endsection
