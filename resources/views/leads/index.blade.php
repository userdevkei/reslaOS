@extends('layouts.app')
@section('title', 'Leads')

@section('content')
    <div class="page-header">
        <div>
            <h1>Leads</h1>
            <p>Every enquiry with an owner and a dated next action. Uncontacted leads escalate after {{ config('crm.leads.first_contact_hours') }} hour(s).</p>
        </div>
        <div class="header-actions">
            <div class="segmented">
                <a href="{{ route('leads.index') }}" class="btn btn-sm {{ $board ? 'btn-ghost' : 'btn-secondary' }}">List</a>
                <a href="{{ route('leads.index', ['view' => 'board']) }}" class="btn btn-sm {{ $board ? 'btn-secondary' : 'btn-ghost' }}">Pipeline</a>
            </div>
            @can('leads.manage')<a href="{{ route('leads.create') }}" class="btn btn-primary btn-sm"><x-icon name="plus"/> New lead</a>@endcan
        </div>
    </div>

    <div class="grid grid-stats">
        @foreach (['new', 'contacted', 'qualified', 'proposal'] as $s)
            <div class="card stat"><div class="stat-icon"><x-icon name="target"/></div><div>
                <div class="stat-label">{{ $stages[$s][0] }}</div>
                <div class="stat-value">{{ $totals[$s]->n ?? 0 }}</div>
                <div class="muted small">KES {{ number_format((float) ($totals[$s]->v ?? 0), 0) }}</div>
            </div></div>
        @endforeach
        <div class="card stat"><div class="stat-icon"><x-icon name="clock"/></div><div><div class="stat-label">Next action overdue</div><div class="stat-value {{ $overdue ? 'text-danger' : '' }}">{{ $overdue }}</div></div></div>
    </div>

    @if ($board)
        <div class="board">
            @foreach (['new', 'contacted', 'qualified', 'proposal'] as $s)
                <div class="board-col">
                    <div class="board-head">{!! '<span class="badge' . ($stages[$s][1] ? ' badge-' . $stages[$s][1] : '') . '">' . e($stages[$s][0]) . '</span>' !!} <span class="muted small">{{ count($cards[$s] ?? []) }}</span></div>
                    @foreach ($cards[$s] ?? [] as $l)
                        <a href="{{ route('leads.show', $l) }}" class="board-card">
                            <div class="strong">{{ $l->title }}</div>
                            <div class="small">{{ $l->name }}{{ $l->company ? ' · ' . $l->company : '' }}</div>
                            <div class="small muted">{{ config("crm.leads.interests.{$l->interest}") }}{{ $l->estimated_value > 0 ? ' · KES ' . number_format((float) $l->estimated_value, 0) : '' }} · score {{ $l->score }}</div>
                            @if ($l->next_action)<div class="small {{ $l->next_action_at?->isPast() ? 'text-danger' : '' }}"><x-icon name="clock"/> {{ $l->next_action }} · {{ $l->next_action_at?->diffForHumans() }}</div>@endif
                            <div class="small muted">{{ $l->owner?->name ?? 'Unassigned' }}</div>
                        </a>
                    @endforeach
                </div>
            @endforeach
        </div>
    @else
        <div class="card">
            <form id="lead-filters" class="filters-inline" data-auto-submit>
                <div class="form-group"><label class="label" for="flt_status">Stage</label>
                    <select id="flt_status" name="status"><option value="open">Open</option><option value="all">All</option>@foreach ($stages as $v => [$l])<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></div>
                <div class="form-group"><label class="label" for="flt_interest">Interest</label>
                    <select id="flt_interest" name="interest"><option value="">All</option>@foreach (config('crm.leads.interests') as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></div>
                <div class="form-group"><label class="label" for="flt_source">Source</label>
                    <select id="flt_source" name="source"><option value="">All</option>@foreach (config('crm.leads.sources') as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></div>
                @can('leads.view_all')
                    <div class="form-group"><label class="label" for="flt_owner">Owner</label>
                        <select id="flt_owner" name="owner_id"><option value="">Everyone</option>@foreach ($owners as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></div>
                @endcan
                <div class="form-group"><span class="label">&nbsp;</span><label class="check small"><input type="checkbox" name="overdue" value="1"> Overdue only</label></div>
            </form>
            <div class="dt-wrap">
                <table class="table table-striped table-sm fs-sm" data-datatable data-ajax="{{ route('leads.data') }}" data-filter-form="#lead-filters">
                    <thead><tr>
                        <th data-data="lead">Lead</th><th data-data="interest">Interest / source</th><th data-data="value" data-class="text-end">Value (KES)</th>
                        <th data-data="score" data-class="text-end">Score</th><th data-data="next">Next action</th><th data-data="owner" data-orderable="false">Owner</th>
                        <th data-data="stage">Stage</th><th data-data="actions" data-orderable="false" data-searchable="false" data-class="text-end">Actions</th>
                    </tr></thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    @endif
@endsection
