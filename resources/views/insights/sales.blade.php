@extends('layouts.app')
@section('title', 'Sales analytics')
@section('content')
    @php($mLabel = fn ($k) => \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $k . '-01')->format('M y'))
    @php($dLabel = fn ($k) => \Illuminate\Support\Carbon::parse($k)->format('j'))
    <div class="page-header">
        <div><h1>Sales analytics</h1><p>{{ $from->format('d M Y') }} – {{ $to->format('d M Y') }}. Revenue is invoiced value excluding VAT, net of credit notes; cost is what the goods cost when they left stock.{{ $allSellers ? '' : ' Your own sales only.' }}</p></div>
        <div class="header-actions"><a href="{{ request()->fullUrlWithQuery(['export' => 1]) }}" class="btn btn-secondary btn-sm"><x-icon name="download"/> Excel</a></div>
    </div>
    <form method="GET" class="inline-search mb-1">
        <select name="period" aria-label="Period" onchange="this.form.submit()">@foreach (['this_month' => 'This month', 'last_month' => 'Last month', 'this_quarter' => 'This quarter', 'ytd' => 'Year to date', 'last_12' => 'Last 12 months', 'custom' => 'Custom dates'] as $k => $l)<option value="{{ $k }}" @selected($preset === $k)>{{ $l }}</option>@endforeach</select>
        @if ($preset === 'custom')<input type="date" name="from" class="input input-sm" value="{{ $from->toDateString() }}" aria-label="From"><input type="date" name="to" class="input input-sm" value="{{ $to->toDateString() }}" aria-label="To"><button class="btn btn-secondary btn-sm">Apply</button>@endif
        <select name="branch" aria-label="Branch" onchange="this.form.submit()"><option value="">All branches</option>@foreach ($branches as $id => $n)<option value="{{ $id }}" @selected($branch === $id)>{{ $n }}</option>@endforeach</select>
        @if ($allSellers)<select name="seller" aria-label="Salesperson" onchange="this.form.submit()"><option value="">All salespeople</option>@foreach ($sellers as $id => $n)<option value="{{ $id }}" @selected($seller === $id)>{{ $n }}</option>@endforeach</select>@endif
    </form>

    <div class="stat-row">
        <div class="stat"><div class="stat-label">Revenue (excl. VAT)</div><div class="stat-value">{{ number_format($d['revenue'], 0) }}</div><div class="small muted">{{ $d['invoices'] }} invoices</div></div>
        <div class="stat"><div class="stat-label">Gross margin</div><div class="stat-value">{{ $d['margin'] !== null ? number_format($d['margin'], 0) : '—' }}</div>
            <div class="small {{ ($d['margin_pct'] ?? 0) < 0 ? 'text-danger' : 'muted' }}">{{ $d['margin_pct'] !== null ? number_format($d['margin_pct'], 1) . '%' : ($seller ? 'Not split by salesperson' : '') }}</div></div>
        <div class="stat"><div class="stat-label">Quotes → orders</div><div class="stat-value">{{ $d['quote_conversion'] !== null ? number_format($d['quote_conversion'], 0) . '%' : '—' }}</div><div class="small muted">{{ $d['quotes_won'] }} won of {{ $d['quotes_sent'] }} sent</div></div>
        <div class="stat"><div class="stat-label">Open pipeline</div><div class="stat-value">{{ number_format($d['pipeline'], 0) }}</div><div class="small muted">Approved / sent quotes, all dates</div></div>
        <div class="stat"><div class="stat-label">Lost sales logged</div><div class="stat-value">{{ number_format($d['lost_value'], 0) }}</div></div>
    </div>

    <div class="grid grid-2">
        <div class="stack">
            @if ($d['by_day']->count() > 1)
                <div class="card"><div class="card-header"><h2 class="card-title">Daily revenue</h2></div><div class="card-body">@include('insights.partials.cols', ['series' => $d['by_day'], 'labelFn' => $dLabel, 'aria' => 'Daily revenue'])</div></div>
            @endif
            <div class="card"><div class="card-header"><h2 class="card-title">Monthly revenue and forecast</h2><span class="muted small">{{ $d['forecast']['note'] }}</span></div><div class="card-body">
                @include('insights.partials.cols', ['series' => $d['forecast']['history'], 'forecast' => $d['forecast']['next'], 'labelFn' => $mLabel, 'aria' => 'Monthly revenue, last 24 months, and 3-month forecast'])
                @if ($d['forecast']['next'])<p class="small mt-1">Forecast (dashed, excl. VAT, all branches): @foreach ($d['forecast']['next'] as $k => $v){{ $mLabel($k) }} <span class="strong">{{ number_format($v, 0) }}</span>{{ $loop->last ? '' : ' · ' }}@endforeach. A trend line, not a target.</p>@endif
            </div></div>
            <div class="card"><div class="card-header"><h2 class="card-title">Top products</h2></div>
                <div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable data-order='[[4,"desc"]]'>
                    <thead><tr><th>SKU</th><th>Product</th><th data-class="text-end">Qty</th><th data-class="text-end">Revenue</th><th data-class="text-end">Margin</th><th data-class="text-end">%</th></tr></thead>
                    <tbody>@foreach ($d['by_product'] as $r) @php($c = $d['cogs_by_product'][$r->product_id] ?? null) @php($m = $c !== null ? $r->v - $c : null)
                        <tr><td class="mono small">{{ $r->sku ?? '—' }}</td><td class="wrap">{{ $r->name ?? 'Non-stock / service' }}</td><td>{{ number_format((float) $r->qty, 0) }}</td><td>{{ number_format((float) $r->v, 0) }}</td>
                            <td class="{{ $m !== null && $m < 0 ? 'text-danger' : '' }}">{{ $m !== null ? number_format($m, 0) : '—' }}</td><td>{{ $m !== null && $r->v > 0 ? number_format($m / $r->v * 100, 1) : '' }}</td></tr>@endforeach</tbody></table></div></div>
        </div>
        <div class="stack">
            <div class="card"><div class="card-header"><h2 class="card-title">By branch</h2></div><div class="card-body">@include('insights.partials.hbars', ['rows' => $d['by_branch']->map(fn ($r) => [$r->name ?? '—', (float) $r->v, null])])</div></div>
            @if ($allSellers && ! $seller)<div class="card"><div class="card-header"><h2 class="card-title">By salesperson</h2></div><div class="card-body">@include('insights.partials.hbars', ['rows' => $d['by_seller']->map(fn ($r) => [$r->name ?: 'Unassigned', (float) $r->v, request()->fullUrlWithQuery(['seller' => $r->uid])])])</div></div>@endif
            <div class="card"><div class="card-header"><h2 class="card-title">Top customers</h2></div><div class="card-body">@include('insights.partials.hbars', ['rows' => $d['by_customer']->map(fn ($r) => [$r->name ?? '—', (float) $r->v, auth()->user()->can('collections.view') && $r->customer_id ? route('collections.statement', $r->customer_id) : null])])</div></div>
        </div>
    </div>
@endsection
