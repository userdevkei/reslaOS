@extends('layouts.app')
@section('title', 'HR events')

@section('content')
    <div class="page-header"><div><a href="{{ route('hr.employees.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to employees</a><h1>HR events</h1>
        <p>Transfers, promotions, salary changes, suspensions, notices and exits — each approved and dated.</p></div>
        <div class="segmented"><a href="?status=open" class="{{ $status === 'open' ? 'active' : '' }}">Open / not yet effective</a><a href="?status=all" class="{{ $status === 'all' ? 'active' : '' }}">All</a></div></div>
    <div class="card"><div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable data-order='[[3,"desc"]]'>
        <thead><tr><th>No.</th><th>Employee</th><th>Event</th><th>Effective</th><th>Raised by</th><th>Status</th></tr></thead>
        <tbody>@foreach ($events as $e)
            <tr><td class="mono"><a href="{{ route('hr.events.show', $e) }}">{{ $e->number }}</a></td><td>{{ $e->employee?->name }} <span class="muted small mono">{{ $e->employee?->number }}</span></td>
                <td>{{ $e->typeLabel() }}</td><td data-order="{{ $e->effective_date->format('Ymd') }}">{{ $e->effective_date->format('d M Y') }}</td><td class="small">{{ $e->creator?->name }}</td><td>{!! $e->statusBadge() !!}</td></tr>
        @endforeach</tbody></table></div></div>
@endsection
