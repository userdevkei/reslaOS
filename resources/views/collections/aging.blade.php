@extends('layouts.app')
@section('title', 'Collections')
@section('content')
    <div class="page-header">
        <div><h1>Aging & collections</h1><p>Unpaid invoices by days past due, as at {{ today()->format('d M Y') }}. Total outstanding KES {{ number_format($rows->sum('total'), 2) }}.</p></div>
        <div class="header-actions"><a href="{{ request()->fullUrlWithQuery(['export' => 1]) }}" class="btn btn-secondary btn-sm"><x-icon name="download"/> Excel</a></div>
    </div>
    <form method="GET" class="inline-search mb-1">
        <select name="branch" aria-label="Branch" onchange="this.form.submit()"><option value="">All branches</option>@foreach ($branches as $id => $n)<option value="{{ $id }}" @selected(request('branch') === $id)>{{ $n }}</option>@endforeach</select>
        <select name="manager" aria-label="Account manager" onchange="this.form.submit()"><option value="">All account managers</option>@foreach ($managers as $id => $n)<option value="{{ $id }}" @selected(request('manager') === $id)>{{ $n }}</option>@endforeach</select>
    </form>
    <div class="stat-row">@foreach ($labels as $k => $l)<div class="stat {{ $k >= 3 && $totals[$k] > 0 ? 'stat-bad' : '' }}"><div class="stat-label">{{ $l }} days</div><div class="stat-value">{{ number_format($totals[$k], 0) }}</div></div>@endforeach</div>
    <div class="card"><div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable data-order='[[{{ 2 + count($labels) }},"desc"]]'>
        <thead><tr><th>Customer</th><th>Terms</th>@foreach ($labels as $l)<th data-class="text-end">{{ $l }}</th>@endforeach<th data-class="text-end">Total</th><th data-class="text-end">On account</th><th>Oldest</th><th>Last paid</th><th data-orderable="false"></th></tr></thead>
        <tbody>@foreach ($rows as $r)
            <tr><td class="strong"><a href="{{ route('collections.statement', $r['customer']) }}">{{ $r['customer']->name }}</a><div class="muted small">{{ $r['customer']->code }} · {{ $r['customer']->phone }}</div></td>
                <td class="small">{{ $r['customer']->payment_mode === 'credit' ? $r['customer']->credit_days . ' days · limit ' . number_format((float) $r['customer']->credit_limit) : 'Cash' }}</td>
                @foreach ($r['buckets'] as $k => $v)<td class="{{ $k >= 3 && $v > 0 ? 'text-danger strong' : '' }}">{{ $v > 0 ? number_format($v, 2) : '' }}</td>@endforeach
                <td class="strong">{{ number_format($r['total'], 2) }}</td><td>{{ $r['credit'] > 0 ? number_format($r['credit'], 2) : '' }}</td>
                <td data-order="{{ $r['oldest'] }}">{{ $r['oldest'] ? $r['oldest'] . ' d' : 'Current' }}</td><td class="small">{{ $r['last_paid'] ? \Illuminate\Support\Carbon::parse($r['last_paid'])->format('d M Y') : 'Never' }}</td>
                <td class="text-end"><a href="{{ route('collections.statement', $r['customer']) }}" class="btn btn-secondary btn-sm">Statement</a></td></tr>
        @endforeach</tbody></table></div></div>
@endsection
