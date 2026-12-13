@extends('layouts.app')
@section('title', 'Workshop')
@section('content')
    <div class="page-header">
        <div><h1>Workshop</h1><p>Bays, jobs on the floor, and everything waiting on a customer, stores or quality check.</p></div>
        <div class="header-actions">
            <form method="GET" class="inline-search"><select name="branch" aria-label="Branch" onchange="this.form.submit()"><option value="">All branches</option>@foreach ($branches as $id => $n)<option value="{{ $id }}" @selected($branch === $id)>{{ $n }}</option>@endforeach</select></form>
            @can('workshop.manage')<a href="{{ route('workshop.jobs.create') }}" class="btn btn-primary btn-sm"><x-icon name="plus"/> Check in vehicle</a>@endcan
        </div>
    </div>
    <div class="stat-row">
        <div class="stat"><div class="stat-label">Booked today</div><div class="stat-value">{{ $counts['today'] }}</div></div>
        <div class="stat"><div class="stat-label">Waiting (estimate / customer / start)</div><div class="stat-value">{{ $counts['waiting'] }}</div></div>
        <div class="stat"><div class="stat-label">On the floor</div><div class="stat-value">{{ $counts['floor'] }}</div></div>
        <div class="stat {{ $counts['ready'] ? 'stat-ok' : '' }}"><div class="stat-label">Ready for collection</div><div class="stat-value">{{ $counts['ready'] }}</div></div>
        <div class="stat"><div class="stat-label">Vehicles on site</div><div class="stat-value">{{ $counts['onsite'] }}</div></div>
    </div>

    <div class="card mb-1"><div class="card-header"><h2 class="card-title">Bays</h2>@can('workshop.settings')<a href="{{ route('workshop.bays') }}" class="btn btn-ghost btn-sm">Manage bays</a>@endcan</div>
        <div class="card-body">
            @if ($bays->isEmpty())<p class="muted">No bays yet.@can('workshop.settings') <a href="{{ route('workshop.bays') }}">Add bays</a> to start allocating work.@endcan</p>@else
            <div class="bay-board">@foreach ($bays as $b) @php($j = $b->currentJob)
                <div class="bay {{ $j ? ($j->status === 'on_hold' ? 'hold' : ($j->status === 'quality_check' ? 'qc' : 'busy')) : '' }}">
                    <div class="bay-head"><span>{{ $b->code }}</span><span class="muted small">{{ $b->name }}</span></div>
                    @if ($j)
                        <a href="{{ route('workshop.jobs.show', $j) }}" class="strong">{{ $j->vehicle?->registration }}</a>
                        <div class="small">{{ $j->number }} · {{ $states[$j->status]['label'] ?? $j->status }}</div>
                        <div class="small muted">{{ $j->technician?->name ?? 'No technician' }}</div>
                        @if ($j->promised_at)<div class="small {{ $j->promised_at->isPast() ? 'text-danger strong' : 'muted' }}">Promised {{ $j->promised_at->format('D H:i') }}</div>@endif
                    @else<div class="muted small">Free</div>@endif
                </div>
            @endforeach</div>@endif
            @if ($clocked->isNotEmpty())<p class="small mt-1"><span class="strong">Clocked on:</span> @foreach ($clocked as $c){{ $c->technician?->name }} → {{ $c->job?->vehicle?->registration }} ({{ $c->liveMinutes() }} min){{ $loop->last ? '' : ' · ' }}@endforeach</p>@endif
        </div></div>

    <form id="job-filters" class="inline-search mb-1"><input type="hidden" name="branch" value="{{ $branch }}">
        <select name="show" aria-label="Show"><option value="open">Open jobs</option><option value="onsite">On site</option><option value="mine">Mine</option>
            @foreach ($states as $k => $s)<option value="{{ $k }}">{{ $s['label'] }}</option>@endforeach<option value="all">All</option></select></form>
    <div class="card"><div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable data-ajax="{{ route('workshop.jobs.data') }}" data-filter-form="#job-filters">
        <thead><tr><th data-data="number">Job</th><th data-data="date">Booked for</th><th data-data="vehicle">Vehicle / customer</th><th data-data="type">Type</th><th data-data="complaint" data-orderable="false">Complaint</th>
            <th data-data="bay" data-orderable="false">Bay · technician</th><th data-data="status">Status</th><th data-data="total" data-class="text-end">Total</th><th data-data="actions" data-orderable="false" data-searchable="false" data-class="text-end"></th></tr></thead><tbody></tbody></table></div></div>
@endsection
