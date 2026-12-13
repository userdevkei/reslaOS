@extends('layouts.app')
@section('title', 'Vehicle sales')

@section('content')
    @php $stages = config('crm.vehicles.stages'); @endphp
    <div class="page-header">
        <div>
            <h1>Vehicle sales</h1>
            <p>Isuzu vehicle enquiries from qualification to handover, each with a sales agent; agent commission is calculated at handover and approved by someone else.</p>
        </div>
        <div class="header-actions">
            <a href="{{ route('vehicles.agents') }}" class="btn btn-secondary btn-sm"><x-icon name="users"/> Agents</a>
            <a href="{{ route('vehicles.commissions') }}" class="btn btn-secondary btn-sm"><x-icon name="credit-card"/> Commissions</a>
        </div>
    </div>
    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif

    <div class="funnel">
        @foreach ($stages as $k => [$label, $tone])
            @continue($k === 'lost')
            <a href="{{ route('vehicles.index', ['stage' => $k]) }}" class="funnel-step {{ $stage === $k ? 'active' : '' }}">
                <span class="small muted">{{ $label }}</span><span class="strong">{{ $funnel[$k]->n ?? 0 }}</span>
                <span class="small muted">KES {{ number_format((float) ($funnel[$k]->v ?? 0) / 1000000, 1) }} M</span>
            </a>
        @endforeach
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Deals</h2>
            <form method="GET" class="inline-form"><select name="stage" class="input input-sm" onchange="this.form.submit()" aria-label="Stage">
                <option value="open" @selected($stage === 'open')>Open</option><option value="all" @selected($stage === 'all')>All</option>
                @foreach ($stages as $k => [$l])<option value="{{ $k }}" @selected($stage === $k)>{{ $l }}</option>@endforeach</select></form>
        </div>
        <div class="dt-wrap">
            <table class="table table-striped table-sm fs-sm" data-datatable data-order='[]'>
                <thead><tr><th>Deal</th><th>Customer</th><th>Model</th><th data-class="text-end">Qty</th><th>Finance</th><th data-class="text-end">Price (KES)</th><th>Agent</th><th>Handover</th><th>Stage</th></tr></thead>
                <tbody>
                @foreach ($deals as $d)
                    <tr>
                        <td><a href="{{ route('vehicles.show', $d) }}" class="sku-link">{{ $d->number }}</a></td>
                        <td>{{ $d->customer?->name ?? $d->lead?->name ?? '—' }}</td>
                        <td>{{ $d->modelLabel() }}<div class="muted small">{{ $d->configuration }}</div></td>
                        <td>{{ $d->quantity }}</td>
                        <td>{{ config("crm.vehicles.finance_types.{$d->finance_type}") }}</td>
                        <td data-order="{{ $d->final_price ?? $d->quoted_price ?? 0 }}">{{ number_format((float) ($d->final_price ?? $d->quoted_price ?? 0), 0) }}</td>
                        <td>{{ $d->agent?->name ?? '—' }}</td>
                        <td>{{ $d->handed_over_at?->format('d M Y') ?? $d->expected_handover?->format('d M Y') ?? '—' }}</td>
                        <td>{!! $d->stageBadge() !!}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>

    @can('vehicles.manage')
        <div class="grid grid-2">
            <form method="POST" action="{{ route('vehicles.store') }}" class="card" data-loading novalidate>
                @csrf
                <div class="card-header"><h2 class="card-title">Open a deal</h2><span class="muted small">Usually from a vehicle lead (Leads → interest "New vehicle")</span></div>
                <div class="card-body"><div class="form-grid">
                    @include('partials.forms.select', ['name' => 'lead_id', 'label' => 'From lead', 'options' => $leads->mapWithKeys(fn ($l) => [$l->id => "{$l->number} — {$l->name}: {$l->title}"])->all(), 'empty' => 'No lead'])
                    @include('partials.forms.select', ['name' => 'vehicle_model_id', 'label' => 'Model', 'options' => $models, 'empty' => 'Choose…'])
                    @include('partials.forms.field', ['name' => 'configuration', 'label' => 'Configuration', 'maxlength' => 255, 'placeholder' => 'Double cab 4x4 auto, white'])
                    @include('partials.forms.field', ['name' => 'quantity', 'label' => 'Units', 'type' => 'number', 'step' => 1, 'value' => 1])
                    @include('partials.forms.select', ['name' => 'finance_type', 'label' => 'Finance', 'options' => config('crm.vehicles.finance_types'), 'value' => 'cash', 'required' => true])
                    @include('partials.forms.select', ['name' => 'agent_id', 'label' => 'Agent', 'options' => $agentList, 'empty' => 'None'])
                    @include('partials.forms.select', ['name' => 'branch_id', 'label' => 'Branch', 'options' => $branches, 'empty' => 'Not set'])
                    @include('partials.forms.field', ['name' => 'budget', 'label' => 'Customer budget (KES)', 'type' => 'number', 'step' => '1'])
                </div></div>
                <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm"><x-icon name="plus"/> Open deal</button></div>
            </form>
            <div class="card">
                <div class="card-header"><h2 class="card-title">Vehicle leads without a deal</h2></div>
                <div class="card-body stack-sm">
                    @forelse ($leads as $l)<div><a href="{{ route('leads.show', $l) }}">{{ $l->number }}</a> {{ $l->name }} — {{ $l->title }} {!! $l->stageBadge() !!}</div>
                    @empty<span class="muted">None.</span>@endforelse
                </div>
            </div>
        </div>
    @endcan
@endsection
