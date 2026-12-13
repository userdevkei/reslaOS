@extends('layouts.app')
@section('title', 'Lost-sales report')

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('lost-sales.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to lost sales</a>
            <h1>Lost-sales report</h1>
            <p>{{ $from->format('d M Y') }} – {{ $to->format('d M Y') }}. Use the top items for purchasing and stocking decisions, and the price gaps for pricing.</p>
        </div>
        <div class="header-actions">
            <a href="{{ request()->fullUrlWithQuery(['export' => 1]) }}" class="btn btn-secondary btn-sm"><x-icon name="download"/> Excel (top items)</a>
        </div>
    </div>

    <div class="card">
        <form class="filters-inline" method="GET">
            @include('partials.forms.field', ['name' => 'from', 'label' => 'From', 'type' => 'date', 'value' => $from->toDateString()])
            @include('partials.forms.field', ['name' => 'to', 'label' => 'To', 'type' => 'date', 'value' => $to->toDateString()])
            @include('partials.forms.select', ['name' => 'branch_id', 'label' => 'Branch', 'options' => $branches, 'value' => request('branch_id'), 'empty' => 'All branches'])
            <div class="form-group"><span class="label">&nbsp;</span><button type="submit" class="btn btn-secondary btn-sm">Apply</button></div>
        </form>
    </div>

    <div class="grid grid-stats">
        <div class="card stat"><div class="stat-icon"><x-icon name="alert"/></div><div><div class="stat-label">Lost sales</div><div class="stat-value">{{ number_format($summary['count']) }}</div></div></div>
        <div class="card stat"><div class="stat-icon"><x-icon name="activity"/></div><div><div class="stat-label">Value lost (KES)</div><div class="stat-value">{{ number_format($summary['value'], 0) }}</div></div></div>
        <div class="card stat"><div class="stat-icon"><x-icon name="check"/></div><div><div class="stat-label">Recovered</div><div class="stat-value">{{ $summary['recovered'] }}</div></div></div>
    </div>

    <div class="grid grid-2">
        <div class="card">
            <div class="card-header"><h2 class="card-title">By reason</h2></div>
            <div class="dt-wrap">
                <table class="table table-striped table-sm fs-sm" data-datatable data-paging="false" data-searching="false" data-order='[[2,"desc"]]'>
                    <thead><tr><th>Reason</th><th data-class="text-end">Count</th><th data-class="text-end">Value (KES)</th><th data-class="text-end">Share</th></tr></thead>
                    <tbody>
                    @foreach ($summary['by_reason'] as $r)
                        <tr><td>{{ $reasons[$r->reason] ?? $r->reason }}</td><td>{{ $r->n }}</td><td data-order="{{ $r->v }}">{{ number_format((float) $r->v, 0) }}</td>
                            <td>{{ $summary['value'] > 0 ? round((float) $r->v / $summary['value'] * 100) . '%' : '—' }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h2 class="card-title">Price gaps</h2><span class="muted small">Lost on price, with the competitor's price</span></div>
            <div class="dt-wrap">
                <table class="table table-striped table-sm fs-sm" data-datatable data-paging="false" data-order='[[3,"desc"]]'>
                    <thead><tr><th>Item</th><th data-class="text-end">Ours</th><th data-class="text-end">Theirs</th><th data-class="text-end">Gap</th></tr></thead>
                    <tbody>
                    @foreach ($summary['price_gaps'] as $g)
                        @php $gap = (float) $g->our_price > 0 ? round(((float) $g->our_price - (float) $g->competitor_price) / (float) $g->our_price * 100, 1) : null; @endphp
                        <tr><td>{{ $g->itemLabel() }}<div class="muted small">{{ $g->competitor }}</div></td><td>{{ number_format((float) $g->our_price, 0) }}</td>
                            <td>{{ number_format((float) $g->competitor_price, 0) }}</td><td data-order="{{ $gap ?? 0 }}">{{ $gap !== null ? $gap . '%' : '—' }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h2 class="card-title">Most-requested items we could not serve</h2></div>
        <div class="dt-wrap">
            <table class="table table-striped table-sm fs-sm" data-datatable data-order='[[2,"desc"]]'>
                <thead><tr><th>Item</th><th>Part no.</th><th data-class="text-end">Times</th><th data-class="text-end">Quantity</th><th data-class="text-end">Value (KES)</th><th data-orderable="false" data-class="text-end"></th></tr></thead>
                <tbody>
                @foreach ($summary['top_items'] as $r)
                    <tr>
                        <td>@if ($r->product)<a href="{{ route('products.show', $r->product) }}" class="sku-link">{{ $r->product->sku }}</a> {{ $r->product->name }}@else<span class="badge badge-warning">Not in catalogue</span> {{ $r->description }}@endif</td>
                        <td class="mono">{{ $r->part_number }}</td><td>{{ $r->n }}</td><td>{{ \App\Services\Stock\Qty::show($r->qty) }}</td><td data-order="{{ $r->v }}">{{ number_format((float) $r->v, 0) }}</td>
                        <td><div class="actions">
                            @if (! $r->product)@can('products.create')<a href="{{ route('products.create') }}" class="btn btn-ghost btn-sm">Add product</a>@endcan
                            @else @can('partners.manage')<a href="{{ route('partners.rfqs.create') }}?product={{ $r->product->id }}" class="btn btn-ghost btn-sm">Source</a>@endcan @endif
                        </div></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection
