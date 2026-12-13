@extends('layouts.app')
@section('title', $lead->title)

@section('content')
    @php $canManage = auth()->user()->can('leads.manage') && $lead->isOpen(); @endphp
    <div class="page-header">
        <div>
            <a href="{{ route('leads.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to leads</a>
            <h1>{{ $lead->title }} {!! $lead->stageBadge() !!}</h1>
            <p><span class="mono">{{ $lead->number }}</span> · {{ $lead->name }}{{ $lead->company ? ' · ' . $lead->company : '' }} · {{ config("crm.leads.interests.{$lead->interest}") }} · score <strong>{{ $lead->score }}</strong>/100</p>
        </div>
        @if ($canManage)
            <div class="header-actions">
                @if (! $lead->customer_id)
                    @can('customers.manage')
                        <form method="POST" action="{{ route('leads.convert', $lead) }}">@csrf<button type="submit" class="btn btn-secondary btn-sm"><x-icon name="users"/> Make customer</button></form>
                    @endcan
                @endif
                @if (in_array($lead->interest, ['parts', 'service', 'fleet', 'other'], true))
                    @can('quotations.create')
                        @if ($lead->customer_id)
                            <a href="{{ route('quotations.create', ['customer' => $lead->customer_id, 'lead' => $lead->id]) }}" class="btn btn-primary btn-sm"><x-icon name="file-text"/> Quote</a>
                        @else
                            <form method="POST" action="{{ route('leads.convert', $lead) }}">@csrf<input type="hidden" name="then" value="quote"><button type="submit" class="btn btn-primary btn-sm"><x-icon name="file-text"/> Quote</button></form>
                        @endif
                    @endcan
                @endif
                @if (in_array($lead->interest, ['vehicle', 'fleet'], true) && $lead->deals->isEmpty())
                    @can('vehicles.manage')
                        <form method="POST" action="{{ route('vehicles.store') }}">@csrf
                            <input type="hidden" name="lead_id" value="{{ $lead->id }}"><input type="hidden" name="finance_type" value="cash">
                            <button type="submit" class="btn btn-primary btn-sm"><x-icon name="car"/> Open vehicle deal</button></form>
                    @endcan
                @endif
                <form method="POST" action="{{ route('leads.win', $lead) }}" data-confirm="Mark {{ $lead->number }} as won?" data-confirm-button="Won" data-confirm-tone="primary">@csrf<button type="submit" class="btn btn-secondary btn-sm"><x-icon name="check"/> Won</button></form>
                <details class="inline-pop">
                    <summary class="btn btn-secondary btn-sm"><x-icon name="clock"/> {{ $lead->stage === 'deferred' ? 'Change deferral' : 'Defer' }}</summary>
                    <form method="POST" action="{{ route('leads.defer', $lead) }}" class="inline-pop-body stack-sm">
                        @csrf
                        <select name="defer_reason" class="input input-sm" aria-label="Why defer">@foreach (config('crm.leads.defer_reasons') as $v => $l)<option value="{{ $v }}" @selected($lead->defer_reason === $v)>{{ $l }}</option>@endforeach</select>
                        <label class="small">Re-open on<input type="date" name="deferred_until" class="input input-sm" required min="{{ today()->addDay()->toDateString() }}" value="{{ $lead->deferred_until?->toDateString() }}"></label>
                        <input type="text" name="defer_note" class="input" maxlength="255" placeholder="Detail (e.g. budget approved in March)" aria-label="Note">
                        <button type="submit" class="btn btn-primary btn-sm">Defer lead</button>
                    </form>
                </details>
                <details class="inline-pop">
                    <summary class="btn btn-ghost-danger btn-sm">Lost</summary>
                    <form method="POST" action="{{ route('leads.lose', $lead) }}" class="inline-pop-body stack-sm">
                        @csrf
                        <select name="lost_reason" class="input input-sm" aria-label="Reason">@foreach (config('crm.leads.lost_reasons') as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select>
                        <input type="text" name="lost_note" class="input" maxlength="255" placeholder="Detail (competitor, price…)" aria-label="Note">
                        <button type="submit" class="btn btn-danger btn-sm">Close as lost</button>
                    </form>
                </details>
            </div>
        @endif
    </div>

    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif
    @if ($duplicates->isNotEmpty())
        <div class="notice notice-warning"><x-icon name="alert"/><span>Other open leads with the same contact: @foreach ($duplicates as $d)<a href="{{ route('leads.show', $d) }}">{{ $d->number }}</a> ({{ $d->owner?->name ?? 'unassigned' }})@if (! $loop->last), @endif @endforeach</span></div>
    @endif
    @if ($lead->isOpen() && $lead->next_action_at?->isPast())
        <div class="notice notice-warning"><x-icon name="clock"/><span>Next action overdue: <strong>{{ $lead->next_action }}</strong> was due {{ $lead->next_action_at->diffForHumans() }}.</span></div>
    @endif

    <div class="product-layout">
        <div class="stack">
            @if ($canManage)
                <form method="POST" action="{{ route('leads.log', $lead) }}" class="card" data-loading novalidate>
                    @csrf
                    <div class="card-header"><h2 class="card-title">Log contact & set next action</h2></div>
                    <div class="card-body">
                        <div class="form-grid">
                            @include('partials.forms.select', ['name' => 'kind', 'label' => 'What happened', 'options' => config('crm.leads.activity_kinds'), 'value' => 'call', 'required' => true])
                            @include('partials.forms.select', ['name' => 'stage', 'label' => 'Move to stage', 'options' => collect(config('crm.leads.stages'))->only(['new', 'contacted', 'qualified', 'proposal'])->map(fn ($s) => $s[0])->all(), 'empty' => 'Keep ' . strtolower(config("crm.leads.stages.{$lead->stage}.0"))])
                            @include('partials.forms.field', ['name' => 'body', 'label' => 'Notes', 'type' => 'textarea', 'required' => true, 'maxlength' => 5000, 'full' => true, 'placeholder' => 'Spoke to the fleet manager; needs prices for 12 sets by Friday…'])
                            @include('partials.forms.field', ['name' => 'next_action', 'label' => 'Next action', 'maxlength' => 190, 'placeholder' => 'Send quotation'])
                            @include('partials.forms.field', ['name' => 'next_action_at', 'label' => 'Due', 'type' => 'datetime-local', 'value' => now()->addDay()->setTime(10, 0)->format('Y-m-d\TH:i')])
                        </div>
                    </div>
                    <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm"><x-icon name="check"/> Save</button></div>
                </form>
            @endif

            <div class="card">
                <div class="card-header"><h2 class="card-title">Activity</h2></div>
                <div class="card-body">
                    @forelse ($lead->activities as $a)
                        @php $icon = match ($a->kind) { 'call' => 'phone', 'whatsapp', 'sms' => 'message', 'email' => 'mail', 'stage' => 'repeat', 'meeting', 'visit' => 'users', default => 'edit' }; @endphp
                        <div class="timeline-item">
                            <div class="timeline-icon"><x-icon :name="$icon"/></div>
                            <div><span class="badge">{{ config("crm.leads.activity_kinds.{$a->kind}", $a->kind === 'stage' ? 'Stage' : ucfirst($a->kind)) }}</span> {!! nl2br(e($a->body)) !!}
                                <div class="muted small">{{ $a->user?->name ?? 'System' }} · {{ local_datetime($a->created_at) }}</div></div>
                        </div>
                    @empty
                        <p class="muted mb-0">Nothing logged yet.</p>
                    @endforelse
                </div>
            </div>

            <form method="POST" action="{{ route('leads.update', $lead) }}" class="card" data-loading novalidate autocomplete="off">
                @csrf @method('PUT')
                <div class="card-header"><h2 class="card-title">Details</h2></div>
                <div class="card-body">@include('leads.partials.form', ['readonly' => ! $canManage])</div>
                @if ($canManage)<div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm">Save</button></div>@endif
            </form>
        </div>

        <aside class="stack">
            <div class="card"><div class="card-body">
                <dl class="kv">
                    <dt>Owner</dt><dd>{{ $lead->owner?->name ?? 'Unassigned' }}</dd>
                    <dt>Next action</dt><dd>{{ $lead->next_action ?? '—' }}@if ($lead->next_action_at)<div class="muted small">{{ local_datetime($lead->next_action_at) }}</div>@endif</dd>
                    <dt>Probability</dt><dd>{{ $lead->probability }}%</dd>
                    <dt>Value</dt><dd>KES {{ number_format((float) $lead->estimated_value, 0) }}</dd>
                    <dt>Contact</dt><dd>{{ $lead->phone ?? '—' }}@if ($lead->email)<div class="muted small">{{ $lead->email }}</div>@endif</dd>
                    @if ($lead->customer)<dt>Customer</dt><dd><a href="{{ route('customers.show', $lead->customer) }}">{{ $lead->customer->name }}</a></dd>@endif
                    @if ($conversation)<dt>Messages</dt><dd><a href="{{ route('conversations.show', $conversation) }}">Open conversation</a></dd>@endif
                    @if ($lead->activity)<dt>Campaign</dt><dd>{{ $lead->activity->code }}<div class="muted small">{{ $lead->activity->title }}</div></dd>@endif
                    @if ($lead->agent)<dt>Agent</dt><dd>{{ $lead->agent->name }}</dd>@endif
                    @if ($lead->stage === 'deferred')<dt>Deferred</dt><dd>Until {{ $lead->deferred_until?->format('d M Y') }} · {{ config("crm.leads.defer_reasons.{$lead->defer_reason}") }}<div class="muted small">{{ $lead->defer_note }} — returns to {{ config("crm.leads.stages.{$lead->stage_before_defer}.0", 'Contacted') }} automatically</div></dd>@endif
                    @if ($lead->stage === 'lost')<dt>Lost</dt><dd>{{ config("crm.leads.lost_reasons.{$lead->lost_reason}") }}<div class="muted small">{{ $lead->lost_note }}</div></dd>@endif
                    <dt>First contact</dt><dd>{{ $lead->first_contact_at ? local_datetime($lead->first_contact_at) : 'Not yet' }}</dd>
                    <dt>Created</dt><dd>{{ local_datetime($lead->created_at) }}<div class="muted small">{{ $lead->creator?->name }}</div></dd>
                </dl>
            </div></div>
            @if ($lead->quotations->isNotEmpty() || $lead->deals->isNotEmpty())
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Linked</h2></div>
                    <div class="card-body stack-sm">
                        @foreach ($lead->quotations as $q)<div><a href="{{ route('quotations.show', $q) }}">{{ $q->reference() }}</a> {!! $q->statusBadge() !!}</div>@endforeach
                        @foreach ($lead->deals as $d)<div><a href="{{ route('vehicles.show', $d) }}">{{ $d->number }}</a> {!! $d->stageBadge() !!}</div>@endforeach
                    </div>
                </div>
            @endif
        </aside>
    </div>
@endsection
