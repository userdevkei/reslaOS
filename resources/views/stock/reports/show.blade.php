@extends('layouts.app')
@section('title', $report[0])

@php
    $cols    = $result['columns'];
    $filters = $result['filters'] ?? [];
    $fmt = function ($col, $v) {
        return match ($col['type']) {
            'qty'     => $v === null ? '' : e(\App\Services\Stock\Qty::show($v)),
            'money'   => $v === null ? '' : number_format((float) $v, 2),
            'date'    => $v ? e(\Illuminate\Support\Carbon::parse($v)->format('d M Y')) : '<span class="muted">—</span>',
            'product' => is_array($v) && $v['id'] ? '<a href="' . route('products.show', [$v['id'], 'stock']) . '" class="sku-link">' . e($v['sku']) . '</a><div class="muted small">' . e($v['name']) . '</div>' : '<strong>' . e(is_array($v) ? $v['sku'] : $v) . '</strong>',
            'link'    => is_array($v) ? ($v['url'] ? '<a href="' . $v['url'] . '" class="sku-link">' . e($v['label']) . '</a>' : '<span class="mono">' . e($v['label']) . '</span>') : '',
            default   => e($v),
        };
    };
@endphp

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('stock.reports') }}" class="back-link"><x-icon name="arrow-left"/> Stock reports</a>
            <h1>{{ $report[0] }}</h1>
            <p>{{ $report[1] }}</p>
        </div>
        @can('stock.export')
            <a href="{{ route('stock.export', array_merge([$key], request()->query())) }}" class="btn btn-secondary"><x-icon name="download"/> Export</a>
        @endcan
    </div>

    <nav class="tabs" aria-label="Reports">
        @foreach ($reports as $k => [$title])
            <a href="{{ route('stock.reports.show', $k) }}" class="tab {{ $k === $key ? 'active' : '' }}">{{ $title }}</a>
        @endforeach
    </nav>

    <div class="card">
        <form method="GET" class="filters-inline report-filters">
            @if (in_array('product', $filters, true))
                <div class="form-group">
                    <label class="label" for="r_product">Product</label>
                    <select id="r_product" name="product" data-remote="{{ route('products.search') }}">
                        @if ($product)<option value="{{ $product->id }}" selected>{{ $product->sku }} — {{ $product->name }}</option>@else<option value="">Choose a product…</option>@endif
                    </select>
                </div>
            @endif
            @if (in_array('warehouse', $filters, true))
                <div class="form-group">
                    <label class="label" for="r_wh">Warehouse</label>
                    <select id="r_wh" name="warehouse">
                        <option value="">All warehouses</option>
                        @foreach ($warehouses as $w)<option value="{{ $w->id }}" @selected(request('warehouse') === $w->id)>{{ $w->code }} — {{ $w->name }}</option>@endforeach
                    </select>
                </div>
            @endif
            @if (in_array('category', $filters, true))
                <div class="form-group">
                    <label class="label" for="r_cat">Category</label>
                    <select id="r_cat" name="category" data-search>
                        <option value="">All categories</option>
                        @foreach ($categories as $id => $path)<option value="{{ $id }}" @selected(request('category') === $id)>{{ $path }}</option>@endforeach
                    </select>
                </div>
            @endif
            @if (in_array('dates', $filters, true))
                <div class="form-group"><label class="label" for="r_from">From</label><input id="r_from" type="date" name="from" class="input" value="{{ request('from', now()->startOfMonth()->toDateString()) }}"></div>
                <div class="form-group"><label class="label" for="r_to">To</label><input id="r_to" type="date" name="to" class="input" value="{{ request('to', now()->toDateString()) }}"></div>
            @endif
            @if (in_array('days', $filters, true))
                <div class="form-group"><label class="label" for="r_days">Idle for (days)</label><input id="r_days" type="number" min="1" name="days" class="input" value="{{ request('days', config('inventory.slow_moving_days')) }}"></div>
            @endif
            <div class="form-group report-go"><button type="submit" class="btn btn-primary"><x-icon name="filter"/> Run</button></div>
        </form>

        @if ($result['meta'])
            <div class="card-body report-meta muted small">@foreach ($result['meta'] as $line)<div>{{ $line }}</div>@endforeach</div>
        @endif

        @if (! empty($result['empty']))
            <div class="empty">{{ $result['empty'] }}</div>
        @else
            <div class="dt-wrap">
                <table class="table table-striped table-sm fs-sm" data-datatable @if ($key === 'stock-card') data-paging="false" @endif>
                    <thead>
                        <tr>
                            @foreach ($cols as $c)
                                <th @if (in_array($c['type'], ['qty', 'money'], true)) data-class="text-end" @endif @if ($key === 'stock-card') data-orderable="false" @endif>{{ $c['label'] }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                    @foreach ($result['rows'] as $row)
                        <tr>
                            @foreach ($cols as $k => $c)
                                @php $v = $row[$k] ?? null; @endphp
                                <td @if (in_array($c['type'], ['qty', 'money'], true)) data-order="{{ (float) $v }}" @elseif ($c['type'] === 'product' && is_array($v)) data-order="{{ $v['sku'] }}" @endif>{!! $fmt($c, $v) !!}</td>
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if ($result['totals'])
                <div class="card-footer-bar totals-bar">
                    @foreach ($cols as $k => $c)
                        @php $v = $result['totals'][$k] ?? null; @endphp
                        @if (in_array($c['type'], ['qty', 'money'], true) && $v !== null)
                            <span>{{ $c['label'] }} <strong>{!! $fmt($c, $v) !!}</strong></span>
                        @elseif ($c['type'] === 'text' && $v)
                            <span class="strong">{{ $v }}</span>
                        @endif
                    @endforeach
                </div>
            @endif
        @endif
    </div>
@endsection
