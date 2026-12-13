@extends('layouts.app')
@section('title', $event->number)

@section('content')
    <div class="page-header"><div><a href="{{ route('hr.employees.show', [$event->employee, 'history']) }}" class="back-link"><x-icon name="arrow-left"/> Back to {{ $event->employee->name }}</a>
        <h1>{{ $event->typeLabel() }} {!! $event->statusBadge() !!}</h1>
        <p><span class="mono">{{ $event->number }}</span> · {{ $event->employee->name }} ({{ $event->employee->number }}) · effective {{ $event->effective_date->format('d M Y') }}</p></div></div>
    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif
    <div class="product-layout">
        <div class="stack">
            <div class="card"><div class="card-header"><h2 class="card-title">Change</h2></div><div class="card-body stack-sm">
                @include('hr.events.partials.changes', ['event' => $event])
                <div><span class="strong">Reason:</span> {!! nl2br(e($event->reason)) !!}</div>
                <div class="small muted">Raised by {{ $event->creator?->name }} {{ local_datetime($event->created_at) }}@if ($event->applied_at) · applied {{ local_datetime($event->applied_at) }}@endif</div>
                @if ($event->evidence)<div><a href="{{ route('hr.events.file', $event) }}" target="_blank" class="btn btn-ghost btn-sm"><x-icon name="paperclip"/> {{ $event->evidence->original_name }}</a></div>@endif
            </div></div>
        </div>
        <aside class="stack">@include('workflow.panel', ['subject' => $event, 'workflow' => 'employee_event'])</aside>
    </div>
@endsection
