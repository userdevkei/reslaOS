@extends('layouts.app')
@section('title', 'Isuzu EA orders')

@section('content')
    <div class="page-header">
        <div>
            <h1>Isuzu East Africa orders</h1>
            <p>Distributor orders sit on top of LPOs (approval, PDF and goods receiving as usual). Here: the distributor's order numbers, what they confirmed, back-ordered and shipped, ETAs, and which customers are waiting.</p>
        </div>
        <div class="header-actions">
            @can('oem_orders.manage')<a href="{{ route('oem.create') }}" class="btn btn-primary btn-sm"><x-icon name="plus"/> Build order</a>@endcan
        </div>
    </div>
    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif

    <div class="grid grid-stats">
        <div class="card stat"><div class="stat-icon"><x-icon name="truck"/></div><div><div class="stat-label">Open orders</div><div class="stat-value">{{ $stats['open'] }}</div></div></div>
        <div class="card stat"><div class="stat-icon"><x-icon name="clock"/></div><div><div class="stat-label">Back-ordered lines</div><div class="stat-value">{{ $stats['backorders'] }}</div></div></div>
        <div class="card stat"><div class="stat-icon"><x-icon name="alert"/></div><div><div class="stat-label">Past ETA</div><div class="stat-value {{ $stats['overdue'] ? 'text-danger' : '' }}">{{ $stats['overdue'] }}</div></div></div>
        <div class="card stat"><div class="stat-icon"><x-icon name="users"/></div><div><div class="stat-label">Lines for waiting customers</div><div class="stat-value">{{ $stats['customers'] }}</div></div></div>
    </div>

    <nav class="tabs" aria-label="Views">
        <a href="{{ route('oem.index') }}" class="tab {{ $tab === 'orders' ? 'active' : '' }}"><x-icon name="file-text"/> Orders</a>
        <a href="{{ route('oem.index', ['tab' => 'backorders']) }}" class="tab {{ $tab === 'backorders' ? 'active' : '' }}"><x-icon name="clock"/> Back-order board</a>
    </nav>

    @if ($tab === 'orders')
        <div class="card"><div class="dt-wrap">
            <table class="table table-striped table-sm fs-sm" data-datatable data-order='[[1,"desc"]]'>
                <thead><tr><th>LPO</th><th>Created</th><th>Type</th><th>Distributor ref.</th><th>LPO status</th><th>Distributor status</th><th>ETA</th><th data-class="text-end">Lines</th><th data-orderable="false" data-class="text-end"></th></tr></thead>
                <tbody>
                @foreach ($orders as $o)
                    <tr>
                        <td><a href="{{ route('purchase-orders.show', $o->purchase_order_id) }}" class="sku-link">{{ $o->purchaseOrder->number }}</a><div class="muted small">{{ $o->purchaseOrder->supplier->name }} → {{ $o->purchaseOrder->warehouse->code }}</div></td>
                        <td data-order="{{ $o->created_at->timestamp }}">{{ $o->created_at->format('d M Y') }}</td>
                        <td>{{ config("crm.oem.order_types.{$o->order_type}") }}</td>
                        <td class="mono">{{ $o->oem_reference ?? '—' }}</td>
                        <td>{!! $o->purchaseOrder->statusBadge() !!}</td>
                        <td>{!! $o->statusBadge() !!}</td>
                        <td data-order="{{ $o->eta?->timestamp ?? 0 }}">{{ $o->eta?->format('d M Y') ?? '—' }}</td>
                        <td>{{ $o->lines_count }}</td>
                        <td><div class="actions"><a href="{{ route('oem.show', $o) }}" class="btn btn-secondary btn-sm">Track</a></div></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div></div>
    @else
        <div class="card"><div class="dt-wrap">
            <table class="table table-striped table-sm fs-sm" data-datatable data-order='[]'>
                <thead><tr><th>Part</th><th>Order</th><th data-class="text-end">Ordered</th><th data-class="text-end">Confirmed</th><th data-class="text-end">Back-order</th><th data-class="text-end">Shipped</th><th data-class="text-end">Received</th><th>ETA</th><th>Status</th><th>Customer waiting</th></tr></thead>
                <tbody>
                @foreach ($lines as $l)
                    @php $late = $l->eta && $l->eta->isPast(); $age = $l->order->submitted_at?->diffInDays(now()); @endphp
                    <tr>
                        <td><span class="sku-link">{{ $l->poLine->product?->sku }}</span><div class="muted small">{{ $l->poLine->product?->oem_number }} {{ $l->superseded_by ? '→ ' . $l->superseded_by : '' }}</div></td>
                        <td><a href="{{ route('oem.show', $l->oem_order_id) }}">{{ $l->order->purchaseOrder->number }}</a><div class="muted small">{{ $l->order->oem_reference }}{{ $age !== null ? ' · ' . (int) $age . ' days' : '' }}</div></td>
                        <td>{{ \App\Services\Stock\Qty::show($l->poLine->quantity) }}</td>
                        <td>{{ \App\Services\Stock\Qty::show($l->confirmed_qty) }}</td>
                        <td class="{{ (float) $l->backorder_qty > 0 ? 'strong' : 'muted' }}">{{ \App\Services\Stock\Qty::show($l->backorder_qty) }}</td>
                        <td>{{ \App\Services\Stock\Qty::show($l->shipped_qty) }}</td>
                        <td>{{ \App\Services\Stock\Qty::show($l->poLine->quantity_received) }}</td>
                        <td data-order="{{ $l->eta?->timestamp ?? PHP_INT_MAX }}" class="{{ $late ? 'text-danger strong' : '' }}">{{ $l->eta?->format('d M Y') ?? '—' }}</td>
                        <td>{!! $l->statusBadge() !!}</td>
                        <td>@if ($l->salesOrderLine)<a href="{{ route('orders.show', $l->salesOrderLine->sales_order_id) }}">{{ $l->salesOrderLine->order->number }}</a><div class="muted small">{{ $l->salesOrderLine->order->customer->name }}</div>@else — @endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div></div>

        @can('oem_orders.manage')
            <form method="POST" action="{{ route('oem.import') }}" enctype="multipart/form-data" class="card" data-loading novalidate>
                @csrf
                <div class="card-header"><h2 class="card-title"><x-icon name="upload"/> Upload the distributor's back-order report</h2></div>
                <div class="card-body">
                    <p class="small muted">Excel or CSV with a header row: <span class="mono">part_number</span> (OEM no. or SKU), optional <span class="mono">order_ref</span> (their order no. or our LPO no.),
                        <span class="mono">confirmed_qty, backorder_qty, shipped_qty, cancelled_qty, eta, superseded_by</span>. Blank cells leave values unchanged. Lines are matched to open orders; unmatched rows are listed.</p>
                    <input type="file" name="file" class="input" accept=".xlsx,.xls,.csv" aria-label="Report file">
                </div>
                <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm">Upload</button></div>
            </form>
        @endcan
    @endif
@endsection
