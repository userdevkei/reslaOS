@extends('layouts.app')
@section('title', 'Sales agents')

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('vehicles.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to vehicle sales</a>
            <h1>Sales agents</h1>
            <p>Staff and external agents who bring vehicle buyers. Commission terms here are applied at handover.</p>
        </div>
    </div>
    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif

    <div class="card"><div class="dt-wrap">
        <table class="table table-striped table-sm fs-sm" data-datatable>
            <thead><tr><th>Agent</th><th>Type</th><th>Region</th><th>Commission</th><th data-class="text-end">Deals</th><th data-class="text-end">Delivered</th><th data-class="text-end">Owed (KES)</th><th>Status</th><th data-orderable="false" data-class="text-end"></th></tr></thead>
            <tbody>
            @foreach ($agents as $a)
                <tr>
                    <td class="strong">{{ $a->name }}<div class="muted small mono">{{ $a->code }}{{ $a->phone ? ' · ' . $a->phone : '' }}</div></td>
                    <td>{{ $a->type === 'internal' ? 'Staff' : 'External' }}</td><td>{{ $a->region ?? '—' }}</td><td>{{ $a->commissionLabel() }}</td>
                    <td>{{ $a->deals_count }}</td><td>{{ $a->delivered_count }}</td><td>{{ number_format((float) $a->owed, 2) }}</td>
                    <td>{!! $a->is_active ? '<span class="badge badge-success">Active</span>' : '<span class="badge">Inactive</span>' !!}</td>
                    <td>@can('vehicles.agents')
                        <details class="inline-pop"><summary class="btn btn-secondary btn-sm">Edit</summary>
                            <form method="POST" action="{{ route('vehicles.agents.update', $a) }}" class="inline-pop-body stack-sm" novalidate>@csrf @method('PUT')
                                <input type="hidden" name="type" value="{{ $a->type }}"><input type="hidden" name="user_id" value="{{ $a->user_id }}">
                                <input type="text" name="name" class="input" value="{{ $a->name }}" maxlength="150" aria-label="Name">
                                <input type="tel" name="phone" class="input" value="{{ $a->phone }}" aria-label="Phone">
                                <input type="text" name="region" class="input" value="{{ $a->region }}" maxlength="80" placeholder="Region" aria-label="Region">
                                <select name="commission_type" class="input input-sm" aria-label="Commission type"><option value="percent" @selected($a->commission_type === 'percent')>% of price</option><option value="fixed" @selected($a->commission_type === 'fixed')>KES per vehicle</option></select>
                                <input type="number" step="any" min="0" name="commission_value" class="input" value="{{ (float) $a->commission_value }}" aria-label="Commission">
                                <input type="hidden" name="is_active" value="0"><label class="check small"><input type="checkbox" name="is_active" value="1" @checked($a->is_active)> Active</label>
                                <button type="submit" class="btn btn-primary btn-sm">Save</button></form></details>
                    @endcan</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div></div>

    @can('vehicles.agents')
        <form method="POST" action="{{ route('vehicles.agents.store') }}" class="card" data-loading novalidate>
            @csrf
            <div class="card-header"><h2 class="card-title">Add an agent</h2></div>
            <div class="card-body"><div class="form-grid">
                @include('partials.forms.select', ['name' => 'type', 'label' => 'Type', 'options' => ['internal' => 'Staff member', 'external' => 'External agent'], 'value' => 'internal', 'required' => true])
                @include('partials.forms.select', ['name' => 'user_id', 'label' => 'Staff member', 'options' => $users, 'empty' => 'Choose…', 'showIf' => 'type:internal'])
                @include('partials.forms.field', ['name' => 'name', 'label' => 'Name', 'maxlength' => 150, 'showIf' => 'type:external'])
                @include('partials.forms.field', ['name' => 'phone', 'label' => 'Phone', 'type' => 'tel'])
                @include('partials.forms.field', ['name' => 'email', 'label' => 'Email', 'type' => 'email'])
                @include('partials.forms.field', ['name' => 'region', 'label' => 'Region', 'maxlength' => 80])
                @include('partials.forms.select', ['name' => 'commission_type', 'label' => 'Commission', 'options' => ['percent' => '% of final price', 'fixed' => 'KES per vehicle'], 'value' => 'percent', 'required' => true])
                @include('partials.forms.field', ['name' => 'commission_value', 'label' => 'Rate / amount', 'type' => 'number', 'required' => true])
            </div></div>
            <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm"><x-icon name="plus"/> Add agent</button></div>
        </form>
    @endcan
@endsection
