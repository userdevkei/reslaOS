@extends('layouts.app')
@section('title', 'Consent & privacy')

@section('content')
    <div class="page-header">
        <div>
            <h1>Consent & privacy</h1>
            <p>Kenya Data Protection Act, 2019: consent by purpose and channel with evidence, the opt-out (suppression) list that every marketing send checks, and data-subject requests with deadlines.</p>
        </div>
        <div class="header-actions">@if ($overdue)<span class="badge badge-danger">{{ $overdue }} request(s) overdue</span>@endif</div>
    </div>

    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif

    <nav class="tabs" aria-label="Sections">
        <a href="{{ route('consent.index', ['tab' => 'requests']) }}" class="tab {{ $tab === 'requests' ? 'active' : '' }}"><x-icon name="file-text"/> Data-subject requests</a>
        <a href="{{ route('consent.index', ['tab' => 'suppressions']) }}" class="tab {{ $tab === 'suppressions' ? 'active' : '' }}"><x-icon name="x"/> Opt-out list</a>
        <a href="{{ route('consent.index', ['tab' => 'changes']) }}" class="tab {{ $tab === 'changes' ? 'active' : '' }}"><x-icon name="clock"/> Recent consent changes</a>
    </nav>

    @if ($tab === 'requests')
        <div class="card">
            <div class="dt-wrap">
                <table class="table table-striped table-sm fs-sm" data-datatable data-order='[]'>
                    <thead><tr><th>Request</th><th>Type</th><th>Requester</th><th>Received</th><th>Due</th><th>Status</th></tr></thead>
                    <tbody>
                    @foreach ($requests as $r)
                        <tr>
                            <td><a href="{{ route('consent.requests.show', $r) }}" class="sku-link">{{ $r->number }}</a></td>
                            <td>{{ config("crm.consent.dsr_types.{$r->type}") }}</td>
                            <td>{{ $r->requester_name }}<div class="muted small">{{ $r->contact }}</div></td>
                            <td data-order="{{ $r->received_at->timestamp }}">{{ local_datetime($r->received_at) }}</td>
                            <td data-order="{{ $r->due_at->timestamp }}" class="{{ $r->isOverdue() ? 'text-danger strong' : '' }}">{{ $r->due_at->format('d M Y') }}</td>
                            <td><span class="badge {{ $r->status === 'completed' ? 'badge-success' : ($r->isOverdue() ? 'badge-danger' : ($r->status === 'rejected' ? '' : 'badge-warning')) }}">{{ str_replace('_', ' ', ucfirst($r->status)) }}</span></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @can('consent.dsr')
            <form method="POST" action="{{ route('consent.requests.store') }}" class="card" data-loading novalidate>
                @csrf
                <div class="card-header"><h2 class="card-title">Record a request</h2><span class="muted small">For a known customer, record it from their consent page so it is linked. Deadlines: config/crm.php (confirm with your Data Protection Officer).</span></div>
                <div class="card-body"><div class="form-grid">
                    @include('partials.forms.select', ['name' => 'type', 'label' => 'Request', 'options' => config('crm.consent.dsr_types'), 'required' => true])
                    @include('partials.forms.field', ['name' => 'received_at', 'label' => 'Received', 'type' => 'datetime-local', 'value' => now()->format('Y-m-d\TH:i')])
                    @include('partials.forms.field', ['name' => 'requester_name', 'label' => 'Requester', 'required' => true, 'maxlength' => 120])
                    @include('partials.forms.field', ['name' => 'contact', 'label' => 'Phone / email', 'required' => true, 'maxlength' => 150])
                    @include('partials.forms.field', ['name' => 'identity_check', 'label' => 'Identity verified by', 'required' => true, 'maxlength' => 120, 'placeholder' => 'National ID seen at counter; called back on registered number…'])
                    @include('partials.forms.field', ['name' => 'details', 'label' => 'What they asked for', 'type' => 'textarea', 'required' => true, 'maxlength' => 5000, 'full' => true])
                </div></div>
                <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm"><x-icon name="plus"/> Open request</button></div>
            </form>
        @endcan
    @elseif ($tab === 'suppressions')
        <div class="card">
            <div class="dt-wrap">
                <table class="table table-striped table-sm fs-sm" data-datatable data-order='[[3,"desc"]]'>
                    <thead><tr><th>Number / email</th><th>Channel</th><th>Reason</th><th>Since</th><th>Party</th><th data-orderable="false" data-class="text-end"></th></tr></thead>
                    <tbody>
                    @foreach ($suppressions as $s)
                        <tr>
                            <td class="mono">{{ $s->handle }}</td><td>{{ $s->channel }}</td><td>{{ str_replace('_', ' ', $s->reason) }}<div class="muted small">{{ $s->notes }}</div></td>
                            <td data-order="{{ $s->created_at->timestamp }}">{{ local_datetime($s->created_at) }}</td>
                            <td>@if ($s->party)<a href="{{ route('consent.party', $s->party) }}">{{ $s->party->display_name }}</a>@else — @endif</td>
                            <td>@can('consent.manage')
                                <details class="inline-pop"><summary class="btn btn-ghost btn-sm">Remove</summary>
                                    <form method="POST" action="{{ route('consent.unsuppress', $s) }}" class="inline-pop-body">@csrf @method('DELETE')
                                        <input type="text" name="note" class="input" required maxlength="255" placeholder="Why (written opt-in?)" aria-label="Reason">
                                        <button type="submit" class="btn btn-danger btn-sm">Remove</button></form></details>
                            @endcan</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @can('consent.manage')
            <form method="POST" action="{{ route('consent.suppress') }}" class="card" novalidate>
                @csrf
                <div class="card-header"><h2 class="card-title">Add to the opt-out list</h2></div>
                <div class="card-body"><div class="form-grid">
                    @include('partials.forms.field', ['name' => 'handle', 'label' => 'Phone or email', 'required' => true, 'maxlength' => 150])
                    @include('partials.forms.select', ['name' => 'channel', 'label' => 'Channel', 'options' => ['all' => 'All channels', 'sms' => 'SMS', 'whatsapp' => 'WhatsApp', 'email' => 'Email'], 'value' => 'all'])
                    @include('partials.forms.select', ['name' => 'reason', 'label' => 'Reason', 'options' => ['manual' => 'Asked us (verbally)', 'complaint' => 'Complaint', 'bounce' => 'Wrong / dead number or address', 'stop_reply' => 'Replied STOP'], 'value' => 'manual'])
                    @include('partials.forms.field', ['name' => 'notes', 'label' => 'Notes', 'maxlength' => 255])
                </div></div>
                <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm">Add</button></div>
            </form>
        @endcan
    @else
        <div class="card">
            <div class="dt-wrap">
                <table class="table table-striped table-sm fs-sm" data-datatable data-order='[[0,"desc"]]'>
                    <thead><tr><th>When</th><th>Person</th><th>Purpose</th><th>Channel</th><th>Status</th><th>Source</th><th>By</th></tr></thead>
                    <tbody>
                    @foreach ($changes as $c)
                        <tr>
                            <td data-order="{{ $c->captured_at->timestamp }}">{{ local_datetime($c->captured_at) }}</td>
                            <td><a href="{{ route('consent.party', $c->party_id) }}">{{ $c->party?->display_name }}</a></td>
                            <td>{{ config("crm.consent.purposes.{$c->purpose}") }}</td><td>{{ config("crm.consent.channels.{$c->channel}") }}</td>
                            <td><span class="badge {{ $c->status === 'granted' ? 'badge-success' : 'badge-warning' }}">{{ $c->status }}</span></td>
                            <td>{{ config("crm.consent.sources.{$c->source}", $c->source) }}</td><td>{{ $c->capturer?->name ?? 'System' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endsection
