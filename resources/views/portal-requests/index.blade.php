@extends('layouts.app')
@section('title', 'Portal requests')

@section('content')
    <div class="page-header">
        <div><h1>Portal requests</h1><p>Quote requests customers sent from the customer portal. Open one, start the quotation, price it and send it — the customer accepts lines online.</p></div>
    </div>
    <nav class="tabs" aria-label="Status">
        @foreach (['open' => 'Open', 'quoted' => 'Quoted', 'closed' => 'Closed', 'cancelled' => 'Cancelled', 'all' => 'All'] as $k => $l)
            <a href="{{ route('portal-requests.index', ['status' => $k]) }}" class="tab {{ $status === $k ? 'active' : '' }}">{{ $l }}</a>
        @endforeach
    </nav>
    <div class="card">
        @if ($requests->isEmpty())
            <div class="empty">No requests here.</div>
        @else
            <div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable data-order='[[1,"desc"]]'>
                <thead><tr><th>Request</th><th>Received</th><th>Customer</th><th>Branch</th><th data-class="text-end">Lines</th><th>Status</th><th>Quotation</th><th data-orderable="false"></th></tr></thead>
                <tbody>@foreach ($requests as $r)
                    <tr>
                        <td class="strong">{{ $r->number }}</td>
                        <td data-order="{{ $r->created_at->format('YmdHi') }}">{{ local_datetime($r->created_at) }}</td>
                        <td>@if ($r->customer)<a href="{{ route('customers.show', $r->customer) }}">{{ $r->customer->name }}</a><div class="muted small mono">{{ $r->customer->code }}</div>@endif<div class="muted small">{{ $r->user?->name }}</div></td>
                        <td>{{ $r->branch?->name ?? '—' }}</td>
                        <td class="text-end">{{ $r->lines_count }}</td>
                        <td>{!! $r->statusBadge() !!}</td>
                        <td>@if ($r->quotation)<a href="{{ route('quotations.show', $r->quotation) }}">{{ $r->quotation->reference() }}</a>@else — @endif</td>
                        <td class="text-end"><a href="{{ route('portal-requests.show', $r) }}" class="btn btn-secondary btn-sm">Open</a></td>
                    </tr>
                @endforeach</tbody>
            </table></div>
        @endif
    </div>
@endsection
