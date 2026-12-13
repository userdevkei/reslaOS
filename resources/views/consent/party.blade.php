@extends('layouts.app')
@section('title', 'Consent — ' . $party->display_name)

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('consent.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to consent & privacy</a>
            <h1>{{ $party->display_name }}</h1>
            <p>Consent register: the latest entry for a purpose and channel decides. Entries are never edited — a change is a new entry.</p>
        </div>
        <div class="header-actions">
            @can('consent.dsr')<a href="{{ route('consent.export', $party) }}" class="btn btn-secondary btn-sm"><x-icon name="download"/> Export personal data</a>@endcan
            @if ($c = $party->customers()->first())<a href="{{ route('customers.show', $c) }}" class="btn btn-ghost btn-sm">Customer {{ $c->code }}</a>@endif
        </div>
    </div>

    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif

    <div class="product-layout">
        <div class="stack">
            <div class="card">
                <div class="card-header"><h2 class="card-title">Current position</h2></div>
                <div class="dt-wrap">
                    <table class="table table-sm fs-sm">
                        <thead><tr><th>Purpose</th>@foreach (['sms', 'whatsapp', 'email', 'call'] as $ch)<th>{{ config("crm.consent.channels.{$ch}") }}</th>@endforeach</tr></thead>
                        <tbody>
                        @foreach (config('crm.consent.purposes') as $p => $label)
                            <tr>
                                <td class="strong">{{ $label }}</td>
                                @foreach (['sms', 'whatsapp', 'email', 'call'] as $ch)
                                    @php $e = $matrix[$p][$ch] ?? null; $implied = in_array($p, config('crm.consent.no_opt_in_needed'), true); @endphp
                                    <td>
                                        @if ($e)<span class="badge {{ $e->status === 'granted' ? 'badge-success' : 'badge-warning' }}" title="{{ config("crm.consent.sources.{$e->source}") }} · {{ local_datetime($e->captured_at) }}">{{ $e->status === 'granted' ? 'Yes' : 'Withdrawn' }}</span>
                                        @elseif ($implied)<span class="badge" title="No opt-in needed for service messages">Allowed</span>
                                        @else<span class="muted">No consent</span>@endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            @can('consent.manage')
                <form method="POST" action="{{ route('consent.record', $party) }}" enctype="multipart/form-data" class="card" data-loading novalidate>
                    @csrf
                    <div class="card-header"><h2 class="card-title">Record consent or withdrawal</h2></div>
                    <div class="card-body">
                        <div class="form-grid">
                            @include('partials.forms.select', ['name' => 'purpose', 'label' => 'Purpose', 'options' => config('crm.consent.purposes'), 'value' => 'marketing', 'required' => true])
                            @include('partials.forms.select', ['name' => 'status', 'label' => 'Decision', 'options' => ['granted' => 'Gives consent', 'withdrawn' => 'Withdraws consent'], 'required' => true])
                            <div class="form-group span-2"><span class="label">Channels <span class="req">*</span></span>
                                <div class="check-row">@foreach (config('crm.consent.channels') as $v => $l)<label class="check small"><input type="checkbox" name="channels[]" value="{{ $v }}" @checked(in_array($v, old('channels', []), true))> {{ $l }}</label>@endforeach</div>
                                @error('channels')<span class="error">{{ $message }}</span>@enderror</div>
                            @include('partials.forms.select', ['name' => 'source', 'label' => 'How it was given', 'options' => collect(config('crm.consent.sources'))->except(['migration', 'system', 'import'])->all(), 'required' => true, 'value' => 'form'])
                            <div class="form-group"><label class="label" for="c_evidence">Evidence (signed form, screenshot)</label><input id="c_evidence" type="file" name="evidence" class="input" accept=".pdf,.jpg,.jpeg,.png"></div>
                            @include('partials.forms.field', ['name' => 'notes', 'label' => 'Notes', 'maxlength' => 255, 'full' => true])
                        </div>
                        @if ($w = config('crm.consent.wording.marketing'))
                            <p class="small muted mt-1">Marketing wording {{ $w['version'] }}: “{{ $w['text'] }}”</p>
                        @endif
                    </div>
                    <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm"><x-icon name="check"/> Record</button></div>
                </form>
            @endcan

            <div class="card">
                <div class="card-header"><h2 class="card-title">History</h2><span class="muted small">Append-only</span></div>
                <div class="dt-wrap">
                    <table class="table table-striped table-sm fs-sm" data-datatable data-order='[[0,"desc"]]'>
                        <thead><tr><th>When</th><th>Purpose</th><th>Channel</th><th>Decision</th><th>Source</th><th>Wording</th><th>By</th><th>Evidence</th></tr></thead>
                        <tbody>
                        @foreach ($history as $h)
                            <tr>
                                <td data-order="{{ $h->captured_at->timestamp }}">{{ local_datetime($h->captured_at) }}@if ($h->notes)<div class="muted small">{{ $h->notes }}</div>@endif</td>
                                <td>{{ config("crm.consent.purposes.{$h->purpose}") }}</td><td>{{ config("crm.consent.channels.{$h->channel}") }}</td>
                                <td><span class="badge {{ $h->status === 'granted' ? 'badge-success' : 'badge-warning' }}">{{ $h->status }}</span></td>
                                <td>{{ config("crm.consent.sources.{$h->source}", $h->source) }}</td><td class="mono small">{{ $h->wording_version ?? '—' }}</td>
                                <td>{{ $h->capturer?->name ?? 'System' }}</td>
                                <td>@if ($h->evidence)<a href="{{ route('consent.evidence', $h) }}" target="_blank" rel="noopener">View</a> {!! $h->evidence->integrityBadge() !!}@else — @endif</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <aside class="stack">
            <div class="card">
                <div class="card-header"><h2 class="card-title">Numbers & addresses</h2></div>
                <div class="card-body stack-sm">
                    @forelse ($handles as $h)
                        <div class="mono">{{ $h['handle'] }} @foreach ($h['suppressed'] as $s)<span class="badge badge-danger" title="{{ $s->notes }}">opted out ({{ $s->channel }})</span>@endforeach</div>
                    @empty
                        <span class="muted">None on record.</span>
                    @endforelse
                </div>
            </div>
            @can('consent.dsr')
                <form method="POST" action="{{ route('consent.requests.store') }}" class="card" novalidate>
                    @csrf <input type="hidden" name="party_id" value="{{ $party->id }}">
                    <input type="hidden" name="requester_name" value="{{ $party->display_name }}">
                    <input type="hidden" name="contact" value="{{ $party->phone ?? $party->email ?? '—' }}">
                    <div class="card-header"><h2 class="card-title">Data-subject request</h2></div>
                    <div class="card-body stack-sm">
                        @include('partials.forms.select', ['name' => 'type', 'label' => 'Request', 'options' => config('crm.consent.dsr_types'), 'required' => true])
                        @include('partials.forms.field', ['name' => 'identity_check', 'label' => 'Identity verified by', 'required' => true, 'maxlength' => 120])
                        @include('partials.forms.field', ['name' => 'details', 'label' => 'Details', 'type' => 'textarea', 'required' => true, 'maxlength' => 5000])
                    </div>
                    <div class="card-footer-bar"><button type="submit" class="btn btn-secondary btn-sm">Open request</button></div>
                </form>
                @foreach ($requests as $r)
                    <div class="small"><a href="{{ route('consent.requests.show', $r) }}">{{ $r->number }}</a> · {{ config("crm.consent.dsr_types.{$r->type}") }} · {{ $r->status }}</div>
                @endforeach
            @endcan
        </aside>
    </div>
@endsection
