@extends('layouts.app')
@section('title', $c->display_name)

@section('content')
    @php $canReply = auth()->user()->can('conversations.reply'); $window = $c->whatsappWindowOpen(); @endphp
    <div class="page-header">
        <div>
            <a href="{{ route('conversations.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to conversations</a>
            <h1>{{ $c->display_name }} @unless ($c->party_id)<span class="badge badge-warning">Unmatched</span>@endunless @if ($c->status === 'closed')<span class="badge">Closed</span>@endif</h1>
            <p>{{ collect([$phone, $email])->filter()->implode(' · ') ?: 'No contact details yet' }}@if ($customer) · <a href="{{ route('customers.show', $customer) }}">{{ $customer->code }}</a>@endif</p>
        </div>
        <div class="header-actions">
            @can('conversations.assign')
                <form method="POST" action="{{ route('conversations.assign', $c) }}" class="inline-form">
                    @csrf
                    <select name="assigned_to" class="input input-sm" aria-label="Assign" onchange="this.form.submit()">
                        <option value="">Unassigned</option>@foreach ($users as $id => $n)<option value="{{ $id }}" @selected($c->assigned_to === $id)>{{ $n }}</option>@endforeach
                    </select>
                </form>
                <form method="POST" action="{{ route('conversations.assign', $c) }}">@csrf
                    <input type="hidden" name="status" value="{{ $c->status === 'open' ? 'closed' : 'open' }}">
                    <button type="submit" class="btn btn-secondary btn-sm">{{ $c->status === 'open' ? 'Close' : 'Reopen' }}</button></form>
            @endcan
            @if (! $c->lead_id)
                @can('leads.manage')<a href="{{ route('leads.create', ['name' => $c->party?->display_name ?? $c->display_name, 'phone' => $phone, 'conversation' => $c->id]) }}" class="btn btn-secondary btn-sm"><x-icon name="target"/> New lead</a>@endcan
            @endif
        </div>
    </div>

    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif

    <div class="product-layout">
        <div class="stack">
            <div class="card">
                <div class="thread" id="thread" data-poll="{{ route('conversations.messages', $c) }}">
                    @include('conversations.partials.messages', ['messages' => $messages])
                    @if ($messages->isEmpty())<p class="muted text-center">No messages yet.</p>@endif
                </div>

                @if ($canReply)
                    <form method="POST" action="{{ route('conversations.send', $c) }}" class="composer" data-loading novalidate>
                        @csrf
                        <div class="composer-tabs" role="tablist">
                            @foreach (['whatsapp' => 'WhatsApp', 'sms' => 'SMS', 'email' => 'Email', 'note' => 'Internal note', 'template' => 'WhatsApp template'] as $ch => $label)
                                <label class="composer-tab"><input type="radio" name="channel" value="{{ $ch }}" @checked(old('channel', $window ? 'whatsapp' : 'sms') === $ch)> {{ $label }}</label>
                            @endforeach
                        </div>
                        @php
                            $sysFrom = app(\App\Integrations\IntegrationManager::class)->mailFrom()[0];
                            $smsFrom = app(\App\Integrations\IntegrationManager::class)->get('sms')->setting('sender_id');
                        @endphp
                        <div class="composer-meta" data-show-if="channel:email">
                            <x-icon name="mail"/> From <span class="strong">{{ $myMailbox?->address ?? $sysFrom }}</span>
                            @unless ($myMailbox)<span class="muted">· system address — add your company mailbox on your employee record to send as yourself</span>@endunless
                        </div>
                        <div class="composer-meta" data-show-if="channel:whatsapp|template">
                            <x-icon name="message"/> From <span class="strong">{{ $myWhatsApp ? $myWhatsApp->address : 'the company WhatsApp number' }}</span>
                        </div>
                        <div class="composer-meta" data-show-if="channel:sms">
                            <x-icon name="phone"/> From <span class="strong">{{ $smsFrom ?: 'the SMS gateway sender ID' }}</span> to {{ $phone ?? 'no number on record' }}
                        </div>
                        <div class="composer-field" data-show-if="channel:email">
                            <input type="text" name="subject" class="input" maxlength="190" placeholder="Subject" aria-label="Subject" value="{{ old('subject') }}">
                        </div>
                        <div class="composer-field composer-field-split" data-show-if="channel:template">
                            <input type="text" name="template" class="input" maxlength="120" placeholder="Approved template name" aria-label="Template" value="{{ old('template') }}">
                            <input type="text" name="language" class="input" maxlength="10" value="en" aria-label="Language">
                        </div>
                        <textarea name="body" rows="3" class="input" maxlength="4000" placeholder="Type a message…" aria-label="Message">{{ old('body') }}</textarea>
                        <div class="composer-foot">
                            <span class="small muted" data-show-if="channel:whatsapp|template">
                                @if ($window) WhatsApp window open until {{ local_datetime($c->last_whatsapp_inbound_at->copy()->addHours((int) config('crm.conversations.whatsapp_window_hours'))) }}.
                                @else WhatsApp free text needs a customer message in the last {{ config('crm.conversations.whatsapp_window_hours') }} h — use SMS or a template.@endif
                            </span>
                            <button type="submit" class="btn btn-primary btn-sm"><x-icon name="send"/> Send</button>
                        </div>
                    </form>
                @endif
            </div>

            @if ($canReply && $phone)
                @can('comms.call')
                    <form method="POST" action="{{ route('conversations.call', $c) }}" class="card" @if ($myPhone) data-confirm="Ring {{ $myPhone['number'] }} ({{ $myPhone['source'] }}) and then connect {{ $phone }}?" data-confirm-button="Call" @endif>
                        @csrf
                        <div class="card-body call-bar">
                            <div class="small">
                                @if ($myPhone)
                                    RESLA rings <span class="strong">{{ $myPhone['number'] }}</span> <span class="muted">({{ $myPhone['source'] }})</span>; answer and {{ $phone }} is dialled.
                                    <span class="muted d-block">Logged in this thread with duration and recording.</span>
                                @else
                                    No phone to ring you on. Add your company phone on your employee record, or the organisation phone in Settings → Organisation.
                                @endif
                            </div>
                            <button type="submit" class="btn btn-primary btn-sm text-nowrap" @disabled(! $myPhone)><x-icon name="phone"/> Call {{ $phone }}</button>
                        </div>
                    </form>
                @endcan
            @endif

            @if ($canReply)
                <div class="grid grid-2">
                    <form method="POST" action="{{ route('conversations.log', $c) }}" class="card" novalidate>
                        @csrf <input type="hidden" name="type" value="call">
                        <div class="card-header"><h2 class="card-title"><x-icon name="phone"/> Log a call</h2></div>
                        <div class="card-body"><div class="form-grid">
                            @include('partials.forms.select', ['name' => 'direction', 'label' => 'Direction', 'options' => ['out' => 'Outgoing', 'in' => 'Incoming'], 'value' => 'out'])
                            @include('partials.forms.select', ['name' => 'outcome', 'label' => 'Outcome', 'options' => config('crm.conversations.call_outcomes'), 'value' => 'answered'])
                            @include('partials.forms.field', ['name' => 'minutes', 'label' => 'Minutes', 'type' => 'number', 'step' => 1])
                            @include('partials.forms.field', ['name' => 'body', 'label' => 'Summary', 'type' => 'textarea', 'maxlength' => 10000, 'full' => true, 'id' => 'call_body'])
                        </div></div>
                        <div class="card-footer-bar"><button type="submit" class="btn btn-secondary btn-sm">Log call</button></div>
                    </form>
                    <form method="POST" action="{{ route('conversations.log', $c) }}" class="card" novalidate>
                        @csrf <input type="hidden" name="type" value="email_in">
                        <div class="card-header"><h2 class="card-title"><x-icon name="mail"/> Log an email received</h2></div>
                        <div class="card-body"><div class="form-grid">
                            @include('partials.forms.field', ['name' => 'subject', 'label' => 'Subject', 'maxlength' => 190, 'full' => true, 'id' => 'em_subject'])
                            @include('partials.forms.field', ['name' => 'body', 'label' => 'Email text', 'type' => 'textarea', 'maxlength' => 10000, 'full' => true, 'id' => 'em_body'])
                        </div></div>
                        <div class="card-footer-bar"><button type="submit" class="btn btn-secondary btn-sm">Add to thread</button></div>
                    </form>
                </div>
            @endif
        </div>

        <aside class="stack">
            @unless ($c->party_id)
                @can('conversations.assign')
                    <form method="POST" action="{{ route('conversations.link', $c) }}" class="card" novalidate>
                        @csrf
                        <div class="card-header"><h2 class="card-title">Who is this?</h2></div>
                        <div class="card-body stack-sm">
                            <span class="small muted">Link {{ $c->handle }} to a customer; the history moves to their thread.</span>
                            <select name="customer_id" data-remote="{{ route('customers.search') }}" data-placeholder="Customer name, code or phone…" aria-label="Customer"><option value="">Customer name, code or phone…</option></select>
                            @can('customers.manage')<a href="{{ route('customers.create') }}" target="_blank" rel="noopener" class="small">Create the customer first</a>@endcan
                        </div>
                        <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm">Link</button></div>
                    </form>
                @endcan
            @endunless

            @if ($customer)
                <div class="card">
                    <div class="card-header"><h2 class="card-title">{{ $customer->name }}</h2>{!! $customer->statusBadge() !!}</div>
                    <div class="card-body">
                        <dl class="kv">
                            <dt>Account</dt><dd><a href="{{ route('customers.show', $customer) }}">{{ $customer->code }}</a> · {{ $customer->termsLabel() }}</dd>
                            <dt>Manager</dt><dd>{{ $customer->accountManager?->name ?? '—' }}</dd>
                            @if ($consent)
                                <dt>Marketing</dt><dd>
                                    @foreach (['sms', 'whatsapp', 'email'] as $ch)
                                        <span class="badge {{ ($consent[$ch]?->status ?? null) === 'granted' ? 'badge-success' : '' }}">{{ $ch }}: {{ ($consent[$ch]?->status ?? null) === 'granted' ? 'yes' : 'no' }}</span>
                                    @endforeach
                                    @can('consent.view')<div class="small"><a href="{{ route('consent.party', $c->party_id) }}">Consent record</a></div>@endcan
                                </dd>
                            @endif
                        </dl>
                    </div>
                </div>
                @if ($quotes->isNotEmpty() || $orders->isNotEmpty())
                    <div class="card"><div class="card-header"><h2 class="card-title">Open business</h2></div><div class="card-body stack-sm">
                        @foreach ($quotes as $q)<div><a href="{{ route('quotations.show', $q) }}">{{ $q->reference() }}</a> {!! $q->statusBadge() !!} <span class="muted small">KES {{ number_format((float) $q->total, 0) }}</span></div>@endforeach
                        @foreach ($orders as $o)<div><a href="{{ route('orders.show', $o) }}">{{ $o->number }}</a> {!! $o->statusBadge() !!} {!! $o->fulfilmentBadge() !!}</div>@endforeach
                    </div></div>
                @endif
                @can('quotations.create')<a href="{{ route('quotations.create', ['customer' => $customer->id, 'lead' => $c->lead_id]) }}" class="btn btn-secondary btn-sm"><x-icon name="file-text"/> New quotation</a>@endcan
            @endif
            @if ($c->lead)
                <div class="card"><div class="card-body"><dl class="kv"><dt>Lead</dt><dd><a href="{{ route('leads.show', $c->lead) }}">{{ $c->lead->number }}</a> {!! $c->lead->stageBadge() !!}</dd></dl></div></div>
            @endif
        </aside>
    </div>
@endsection

@push('scripts')
<script>
    (function () {
        var thread = document.getElementById('thread');
        if (!thread) return;
        thread.scrollTop = thread.scrollHeight;
        function last() { var m = thread.querySelectorAll('[data-at]'); return m.length ? m[m.length - 1].getAttribute('data-at') : ''; }
        setInterval(function () {
            if (document.hidden) return;
            fetch(thread.getAttribute('data-poll') + '?after=' + encodeURIComponent(last()), {credentials: 'same-origin', headers: {Accept: 'text/html'}})
                .then(function (r) { return r.ok ? r.text() : ''; })
                .then(function (html) {
                    if (!html.trim()) return;
                    var nearBottom = thread.scrollHeight - thread.scrollTop - thread.clientHeight < 80;
                    thread.insertAdjacentHTML('beforeend', html);
                    if (nearBottom) thread.scrollTop = thread.scrollHeight;
                }).catch(function () {});
        }, 15000);
    })();
</script>
@endpush
