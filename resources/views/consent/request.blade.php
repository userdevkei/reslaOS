@extends('layouts.app')
@section('title', $dsr->number)

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('consent.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to consent & privacy</a>
            <h1><span class="mono">{{ $dsr->number }}</span> <span class="badge {{ $dsr->status === 'completed' ? 'badge-success' : ($dsr->isOverdue() ? 'badge-danger' : 'badge-warning') }}">{{ str_replace('_', ' ', ucfirst($dsr->status)) }}</span></h1>
            <p>{{ config("crm.consent.dsr_types.{$dsr->type}") }} · {{ $dsr->requester_name }} · due {{ $dsr->due_at->format('d M Y') }}{{ $dsr->isOverdue() ? ' (overdue)' : '' }}</p>
        </div>
        @if ($dsr->party && in_array($dsr->type, ['access', 'portability'], true))
            <div class="header-actions"><a href="{{ route('consent.export', $dsr->party) }}" class="btn btn-secondary btn-sm"><x-icon name="download"/> Export their data (JSON)</a></div>
        @endif
    </div>
    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif

    <div class="product-layout">
        <div class="stack">
            <div class="card"><div class="card-header"><h2 class="card-title">Request</h2></div><div class="card-body">{!! nl2br(e($dsr->details)) !!}</div></div>
            @if ($dsr->outcome)<div class="card"><div class="card-header"><h2 class="card-title">Outcome</h2></div><div class="card-body">{!! nl2br(e($dsr->outcome)) !!}</div></div>@endif
            @if (in_array($dsr->status, ['open', 'in_progress'], true))
                <form method="POST" action="{{ route('consent.requests.update', $dsr) }}" enctype="multipart/form-data" class="card" data-loading novalidate>
                    @csrf @method('PUT')
                    <div class="card-header"><h2 class="card-title">Update</h2></div>
                    <div class="card-body"><div class="form-grid">
                        @include('partials.forms.select', ['name' => 'status', 'label' => 'Status', 'options' => ['in_progress' => 'In progress', 'completed' => 'Completed', 'rejected' => 'Rejected (with reason)'], 'value' => 'completed'])
                        <div class="form-group"><label class="label" for="dsr_ev">Evidence (reply sent, export)</label><input id="dsr_ev" type="file" name="evidence" class="input"></div>
                        @include('partials.forms.field', ['name' => 'outcome', 'label' => 'What was done / reply to the person', 'type' => 'textarea', 'required' => true, 'maxlength' => 5000, 'full' => true])
                    </div>
                    @if (in_array($dsr->type, ['objection', 'erasure'], true))<p class="small muted">Completing an objection or erasure withdraws all marketing consent and adds their numbers/addresses to the opt-out list. Records the law requires you to keep (invoices, tax) are not deleted — say so in the reply.</p>@endif
                    </div>
                    <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm">Save</button></div>
                </form>
            @endif
        </div>
        <aside class="stack"><div class="card"><div class="card-body"><dl class="kv">
            <dt>Contact</dt><dd>{{ $dsr->contact }}</dd>
            <dt>Identity</dt><dd>{{ $dsr->identity_check ?? '—' }}</dd>
            <dt>Person</dt><dd>@if ($dsr->party)<a href="{{ route('consent.party', $dsr->party) }}">{{ $dsr->party->display_name }}</a>@else Not linked @endif</dd>
            <dt>Received</dt><dd>{{ local_datetime($dsr->received_at) }}</dd>
            @if ($dsr->completed_at)<dt>Closed</dt><dd>{{ local_datetime($dsr->completed_at) }}<div class="muted small">{{ $dsr->handler?->name }}</div></dd>@endif
            @if ($dsr->evidence)<dt>Evidence</dt><dd>{{ $dsr->evidence->original_name }} {!! $dsr->evidence->integrityBadge() !!}</dd>@endif
        </dl></div></div></aside>
    </div>
@endsection
