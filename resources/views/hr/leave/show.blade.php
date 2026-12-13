@extends('layouts.app')
@section('title', $req->number)

@section('content')
    <div class="page-header"><div><a href="{{ url()->previous() }}" class="back-link"><x-icon name="arrow-left"/> Back</a>
        <h1>{{ $req->type->name }} {!! $req->statusBadge() !!}</h1>
        <p><span class="mono">{{ $req->number }}</span> · {{ $req->employee->name }} · {{ $req->start_date->format('D d M Y') }} – {{ $req->end_date->format('D d M Y') }}{{ $req->half_day ? ' (half day)' : '' }} · <span class="strong">{{ (float) $req->days }} {{ $req->type->working_days ? 'working' : 'calendar' }} day(s)</span></p></div></div>
    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif
    <div class="product-layout">
        <div class="stack">
            <div class="card"><div class="card-body"><dl class="kv kv-2">
                <dt>Pay</dt><dd>{{ $req->type->payLabel() }}</dd>
                <dt>Reliever</dt><dd>{{ $req->reliever?->name ?? '—' }}</dd>
                <dt>Contact while away</dt><dd>{{ $req->contact_while_away ?? '—' }}</dd>
                <dt>Supervisor</dt><dd>{{ $req->employee->supervisor?->name ?? '— (HR decides)' }}</dd>
                <dt>Submitted by</dt><dd>{{ $req->creator?->name }} {{ local_datetime($req->created_at) }}</dd>
                <dt>Document</dt><dd>@if ($req->evidence)<a href="{{ route('hr.leave.file', $req) }}" target="_blank">{{ $req->evidence->original_name }}</a>@else{{ $req->type->requires_document ? 'Outstanding' : '—' }}@endif</dd>
            </dl>@if ($req->reason)<div class="msg-preview mt-1">{!! nl2br(e($req->reason)) !!}</div>@endif</div></div>
            <div class="card"><div class="card-header"><h2 class="card-title">Balances {{ $req->start_date->year }}</h2></div><div class="card-body">@include('hr.leave.partials.balances', ['summary' => $summary])</div></div>
            @if ($clash->isNotEmpty())
                <div class="notice notice-warning"><x-icon name="users"/><span><span class="strong">Same department, same dates:</span> {{ $clash->map(fn ($c) => $c->employee->name . ' (' . $c->start_date->format('d M') . '–' . $c->end_date->format('d M') . ')')->implode(', ') }}.</span></div>
            @endif
        </div>
        <aside class="stack">@include('workflow.panel', ['subject' => $req, 'workflow' => 'leave_request'])</aside>
    </div>
@endsection
