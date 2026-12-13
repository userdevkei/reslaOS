@extends('layouts.app')
@section('title', 'Cash today')
@section('content')
    <div class="page-header">
        <div><h1>Cash {{ $day->isToday() ? 'today' : 'on ' . $day->format('D d M Y') }}</h1><p>Money received, invoices raised, what customers owe, and what needs someone to act. Figures update as receipts post.</p></div>
        <form method="GET" class="inline-search">
            <input type="date" name="date" class="input input-sm" value="{{ $day->toDateString() }}" max="{{ today()->toDateString() }}" onchange="this.form.submit()" aria-label="Date">
            <select name="branch" aria-label="Branch" onchange="this.form.submit()"><option value="">All branches</option>@foreach ($branches as $id => $n)<option value="{{ $id }}" @selected($branch === $id)>{{ $n }}</option>@endforeach</select>
            @unless ($day->isToday())<a href="{{ route('insights.cash', array_filter(['branch' => $branch])) }}" class="btn btn-ghost btn-sm">Today</a>@endunless
        </form>
    </div>

    @php($delta = $d['receipts_total'] - $d['yesterday'])
    <div class="stat-row">
        <div class="stat"><div class="stat-label">Received</div><div class="stat-value">{{ number_format($d['receipts_total'], 0) }}</div>
            <div class="small {{ $delta >= 0 ? 'text-success' : 'text-danger' }}">{{ $delta >= 0 ? '▲' : '▼' }} {{ number_format(abs($delta), 0) }} vs previous day</div></div>
        <div class="stat"><div class="stat-label">Invoiced (incl. VAT)</div><div class="stat-value">{{ number_format($d['invoiced'], 0) }}</div>@if ($d['credited'])<div class="small muted">Credit notes {{ number_format($d['credited'], 0) }}</div>@endif</div>
        <div class="stat"><div class="stat-label">Orders confirmed ({{ $d['orders_n'] }})</div><div class="stat-value">{{ number_format($d['orders'], 0) }}</div>@if ($d['counter_n'])<div class="small muted">Counter {{ $d['counter_n'] }} · {{ number_format($d['counter'], 0) }}</div>@endif</div>
        <div class="stat"><div class="stat-label">Receivable</div><div class="stat-value">{{ number_format($d['receivable'], 0) }}</div><div class="small {{ $d['overdue'] > 0 ? 'text-danger' : 'muted' }}">Overdue {{ number_format($d['overdue'], 0) }}</div></div>
        <div class="stat {{ $d['mpesa_unmatched'] ? 'stat-bad' : '' }}"><div class="stat-label">M-Pesa received{{ $branch ? ' (all branches)' : '' }}</div><div class="stat-value">{{ number_format($d['mpesa_in'], 0) }}</div><div class="small">{{ $d['mpesa_unmatched'] }} not receipted</div></div>
    </div>

    <div class="grid grid-2">
        <div class="stack">
            <div class="card"><div class="card-header"><h2 class="card-title">Receipts by method</h2><a href="{{ route('payments.index') }}" class="btn btn-ghost btn-sm">All receipts</a></div><div class="card-body">
                @include('insights.partials.hbars', ['rows' => $d['receipts']->map(fn ($v, $k) => [$methods[$k] ?? $k, $v, null])->sortByDesc(1), 'dp' => 2])</div></div>
            <div class="card"><div class="card-header"><h2 class="card-title">Latest receipts</h2></div>
                <div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable data-order='[]'>
                    <thead><tr><th>Receipt</th><th>Customer</th><th>Method</th><th>Reference</th><th data-class="text-end">Amount</th></tr></thead>
                    <tbody>@foreach ($d['recent'] as $p)<tr><td><a href="{{ route('payments.show', $p) }}" class="mono">{{ $p->number }}</a></td><td>{{ $p->customer?->name }}</td><td>{{ $methods[$p->method] ?? $p->method }}</td><td class="mono small">{{ $p->reference }}</td><td>{{ number_format((float) $p->amount, 2) }}</td></tr>@endforeach</tbody></table></div></div>
        </div>
        <div class="stack">
            <div class="card"><div class="card-header"><h2 class="card-title">Needs attention</h2></div><div class="card-body">
                <ul class="attention-list">@foreach ($d['attention'] as [$label, $n, $url, $perm])
                    <li><span class="{{ $n ? 'strong' : 'muted' }}">{{ $label }}</span>@if ($n)@can($perm)<a href="{{ $url }}" class="badge badge-warning">{{ $n }}</a>@else<span class="badge badge-warning">{{ $n }}</span>@endcan @else<span class="badge badge-success">0</span>@endif</li>
                @endforeach</ul></div></div>
            <div class="card"><div class="card-header"><h2 class="card-title">Collections due {{ $day->isToday() ? 'today' : $day->format('d M') }}</h2>@can('collections.view')<a href="{{ route('collections.aging') }}" class="btn btn-ghost btn-sm">Aging</a>@endcan</div><div class="card-body stack-sm small">
                <div>Invoices falling due: <span class="strong">KES {{ number_format($d['due_today'], 2) }}</span></div>
                <div>Money on account (unallocated): <span class="strong">KES {{ number_format($d['on_account'], 2) }}</span></div>
                @forelse ($d['promises_today'] as $pr)
                    <div>Promise: @can('collections.view')<a href="{{ route('collections.statement', $pr->customer_id) }}">{{ $pr->customer?->name }}</a>@else{{ $pr->customer?->name }}@endcan · KES {{ number_format((float) $pr->promise_amount, 2) }}</div>
                @empty<div class="muted">No promises to pay due.</div>@endforelse
            </div></div>
        </div>
    </div>
@endsection
