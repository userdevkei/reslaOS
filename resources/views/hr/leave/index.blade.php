@extends('layouts.app')
@section('title', 'Leave')

@section('content')
    <div class="page-header">
        <div><h1>Leave</h1><p>{{ auth()->user()->can('hr.leave.approve') ? 'All requests.' : 'Requests from staff who report to you.' }} Decide from the request page.</p></div>
        <div class="header-actions">
            <a href="{{ route('hr.leave.calendar') }}" class="btn btn-secondary btn-sm"><x-icon name="calendar"/> Calendar</a>
            @can('hr.leave.manage')<a href="{{ route('hr.leave.balances') }}" class="btn btn-secondary btn-sm">Balances</a><a href="{{ route('hr.leave.types') }}" class="btn btn-secondary btn-sm">Types & holidays</a>@endcan
            <a href="{{ route('hr.leave.create') }}" class="btn btn-primary btn-sm"><x-icon name="plus"/> Request leave</a>
        </div>
    </div>
    <div class="segmented mb-1">@foreach (['pending' => 'Awaiting decision', 'approved' => 'Approved', 'rejected' => 'Declined', 'cancelled' => 'Cancelled', 'all' => 'All'] as $k => $l)<a href="?status={{ $k }}" class="{{ $status === $k ? 'active' : '' }}">{{ $l }}</a>@endforeach</div>
    <div class="card"><div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable>
        <thead><tr><th>No.</th><th>Employee</th><th>Type</th><th>From</th><th>To</th><th data-class="text-end">Days</th><th>Reliever</th><th>Submitted</th><th>Status</th></tr></thead>
        <tbody>@foreach ($requests as $r)
            <tr><td class="mono"><a href="{{ route('hr.leave.show', $r) }}">{{ $r->number }}</a></td><td class="strong">{{ $r->employee->name }}</td><td>{{ $r->type->name }}</td>
                <td data-order="{{ $r->start_date->format('Ymd') }}">{{ $r->start_date->format('D d M Y') }}</td><td>{{ $r->end_date->format('D d M Y') }}{{ $r->half_day ? ' (½)' : '' }}</td>
                <td>{{ (float) $r->days }}</td><td>{{ $r->reliever?->name ?? '—' }}</td><td data-order="{{ $r->created_at->format('YmdHi') }}" class="small">{{ local_datetime($r->created_at) }}</td><td>{!! $r->statusBadge() !!}</td></tr>
        @endforeach</tbody></table></div></div>
@endsection
