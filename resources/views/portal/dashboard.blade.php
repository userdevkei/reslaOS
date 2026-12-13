@extends('layouts.portal')
@section('title', 'Home')

@section('content')
    <div class="page-header">
        <div>
            <h1>Welcome, {{ auth()->user()->first_name }}</h1>
            <p>{{ $portalCustomer->name }} · account {{ $portalCustomer->code }}@if ($portalCustomer->branch) · {{ $portalCustomer->branch->name }}@endif</p>
        </div>
    </div>

    <div class="kpi-grid mb-3">
        <a href="{{ route('portal.quotes.index') }}" class="kpi {{ $stats['quotes_waiting'] ? 'kpi-warn' : '' }}"><span class="kpi-label">Quotations awaiting your reply</span><span class="kpi-value">{{ $stats['quotes_waiting'] }}</span><span class="kpi-meta">Accept the lines you want online</span></a>
        <a href="{{ route('portal.orders.index') }}" class="kpi"><span class="kpi-label">Open orders</span><span class="kpi-value">{{ $stats['orders_open'] }}</span><span class="kpi-meta">Awaiting confirmation or delivery</span></a>
        <a href="{{ route('portal.statement') }}" class="kpi {{ $stats['overdue'] > 0 ? 'kpi-bad' : '' }}"><span class="kpi-label">Balance due</span><span class="kpi-value">{{ format_money($stats['balance']) }}</span><span class="kpi-meta">{{ $stats['overdue'] > 0 ? format_money($stats['overdue']) . ' overdue' : 'Nothing overdue' }}</span></a>
        <a href="{{ route('portal.jobs.index') }}" class="kpi {{ $stats['jobs_waiting'] ? 'kpi-warn' : '' }}"><span class="kpi-label">Vehicles with us</span><span class="kpi-value">{{ $stats['jobs_on_site'] }}</span><span class="kpi-meta">{{ $stats['jobs_waiting'] ? $stats['jobs_waiting'] . ' estimate(s) need your authorisation' : 'Service status' }}</span></a>
    </div>

    <div class="grid grid-2">
        <div class="stack">
            <div class="card">
                <div class="card-header"><h2 class="card-title">Quotations to review</h2><a href="{{ route('portal.quotes.index') }}" class="small">All quotations</a></div>
                @if ($quotes->isEmpty())
                    <div class="empty">Nothing waiting. @can('portal.request')<a href="{{ route('portal.requests.create') }}">Request a quote</a>@endcan</div>
                @else
                    <table class="table table-sm fs-sm">
                        <thead><tr><th>Quotation</th><th>Valid until</th><th class="text-end">Total</th><th></th></tr></thead>
                        <tbody>@foreach ($quotes as $q)
                            <tr><td class="strong">{{ $q->reference() }}</td><td>{{ $q->valid_until->format('d/m/Y') }}</td><td class="text-end">{{ format_money($q->total) }}</td>
                                <td class="text-end"><a href="{{ route('portal.quotes.show', $q->id) }}" class="btn btn-primary btn-sm">Review</a></td></tr>
                        @endforeach</tbody>
                    </table>
                @endif
            </div>

            <div class="card">
                <div class="card-header"><h2 class="card-title">Vehicles in our workshop</h2><a href="{{ route('portal.jobs.index') }}" class="small">All service jobs</a></div>
                @if ($jobs->isEmpty())
                    <div class="empty">No vehicles with us right now.</div>
                @else
                    <ul class="activity-list">
                        @foreach ($jobs as $j)
                            <li><a href="{{ route('portal.jobs.show', $j->id) }}" class="activity-text strong">{{ $j->vehicle?->registration ?? $j->number }}</a>
                                @include('portal.partials.job-badge', ['status' => $j->status])
                                <span class="muted small">{{ $j->number }}@if ($j->promised_at) · promised {{ local_datetime($j->promised_at) }}@endif</span></li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>

        <div class="stack">
            <div class="card">
                <div class="card-header"><h2 class="card-title">Unpaid invoices</h2><a href="{{ route('portal.invoices.index') }}" class="small">All invoices</a></div>
                @if ($invoices->isEmpty())
                    <div class="empty">You're all paid up. Thank you!</div>
                @else
                    <ul class="activity-list">
                        @foreach ($invoices as $inv)
                            <li><a href="{{ route('portal.invoices.pdf', $inv->id) }}" target="_blank" class="activity-text strong">{{ $inv->number }}</a>
                                <span class="badge {{ $inv->daysOverdue() ? 'badge-danger' : '' }}">{{ format_money($inv->balance) }}</span>
                                <span class="muted small">due {{ $inv->due_date?->format('d/m/Y') ?? '—' }}{{ $inv->daysOverdue() ? ' · ' . $inv->daysOverdue() . ' days overdue' : '' }}</span></li>
                        @endforeach
                    </ul>
                @endif
            </div>
            <div class="card">
                <div class="card-body stack">
                    <h2 class="card-title mb-0">Need parts or a service?</h2>
                    <p class="muted mb-0">Tell us what you need — part numbers, descriptions, your vehicle — and we'll send a quotation you can accept right here.</p>
                    @can('portal.request')<a href="{{ route('portal.requests.create') }}" class="btn btn-primary btn-sm"><x-icon name="plus"/> Request a quote</a>@endcan
                    @if ($stats['requests_open'])<a href="{{ route('portal.requests.index') }}" class="small">{{ $stats['requests_open'] }} request(s) in progress</a>@endif
                </div>
            </div>
        </div>
    </div>
@endsection
