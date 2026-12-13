@extends('layouts.app')
@section('title', 'Employees')

@section('content')
    <div class="page-header">
        <div>
            <h1>Employees</h1>
            <p>{{ $counts->except('exited')->sum() }} current · {{ $counts['probation'] ?? 0 }} on probation · {{ $counts['on_notice'] ?? 0 }} serving notice · {{ $counts['exited'] ?? 0 }} exited</p>
        </div>
        <div class="header-actions">
            <a href="{{ route('hr.employees.export') }}" class="btn btn-secondary btn-sm"><x-icon name="download"/> Excel</a>
            @can('hr.manage')
                <a href="{{ route('hr.events.index') }}" class="btn btn-secondary btn-sm"><x-icon name="clock"/> Open HR events</a>
                @can('hr.link_users')<a href="{{ route('hr.employees.from-users') }}" class="btn btn-secondary btn-sm"><x-icon name="users"/> From users</a>@endcan
                <a href="{{ route('hr.employees.create') }}" class="btn btn-primary btn-sm"><x-icon name="plus"/> New employee</a>
            @endcan
        </div>
    </div>

    <form method="GET" class="inline-search mb-1">
        <div class="segmented">
            @foreach (['current' => 'Current', 'probation' => 'Probation', 'on_notice' => 'Notice', 'suspended' => 'Suspended', 'exited' => 'Exited', 'all' => 'All'] as $k => $l)
                <a href="{{ request()->fullUrlWithQuery(['status' => $k]) }}" class="{{ $status === $k ? 'active' : '' }}">{{ $l }}</a>
            @endforeach
        </div>
        <select name="branch" class="input input-sm" aria-label="Branch" onchange="this.form.submit()"><option value="">All branches</option>@foreach ($branches as $id => $n)<option value="{{ $id }}" @selected(request('branch') === $id)>{{ $n }}</option>@endforeach</select>
        <select name="department" class="input input-sm" aria-label="Department" onchange="this.form.submit()"><option value="">All departments</option>@foreach ($departments as $id => $n)<option value="{{ $id }}" @selected(request('department') === $id)>{{ $n }}</option>@endforeach</select>
        <input type="hidden" name="status" value="{{ $status }}">
    </form>

    <div class="card"><div class="dt-wrap">
        <table class="table table-striped table-sm fs-sm" data-datatable>
            <thead><tr><th>No.</th><th>Name</th><th>Job title</th><th>Department</th><th>Branch</th><th>Reports to</th><th>Type</th><th>Hired</th><th>Service</th><th>Login</th><th>Status</th></tr></thead>
            <tbody>
            @foreach ($list as $e)
                <tr>
                    <td class="mono">{{ $e->number }}</td>
                    <td class="strong"><a href="{{ route('hr.employees.show', $e) }}">{{ $e->name }}</a>@if ($e->phone)<div class="muted small">{{ $e->phone }}</div>@endif</td>
                    <td>{{ $e->job_title ?? '—' }}</td><td>{{ $e->department?->name ?? '—' }}</td><td>{{ $e->branch?->name ?? '—' }}</td>
                    <td>{{ $e->supervisor?->name ?? '—' }}</td><td>{{ config("hr.employment_types.{$e->employment_type}") }}</td>
                    <td data-order="{{ $e->hire_date?->format('Ymd') }}">{{ $e->hire_date?->format('d M Y') }}</td><td>{{ $e->serviceLabel() }}</td>
                    <td>{!! $e->user ? ($e->user->is_active ? '<span class="badge badge-success">Linked</span>' : '<span class="badge">Disabled</span>') : '<span class="muted small">—</span>' !!}</td>
                    <td>{!! $e->statusBadge() !!}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div></div>
@endsection
