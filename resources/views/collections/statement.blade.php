@extends('layouts.app')
@section('title', 'Statement — ' . $st['customer']->name)
@section('content')
    @php $c = $st['customer']; @endphp
    <div class="page-header">
        <div><a href="{{ route('collections.aging') }}" class="back-link"><x-icon name="arrow-left"/> Aging</a><h1>{{ $c->name }}</h1>
            <p><span class="mono">{{ $c->code }}</span> · {{ $c->payment_mode === 'credit' ? $c->credit_days . ' days credit, limit KES ' . number_format((float) $c->credit_limit, 2) : 'Cash customer' }} · {{ collect([$c->phone, $c->email])->filter()->implode(' · ') }}</p></div>
        <div class="header-actions">
            <form method="GET" class="inline-form"><input type="date" name="from" value="{{ $st['from']->toDateString() }}" class="input" aria-label="From"><input type="date" name="to" value="{{ $st['to']->toDateString() }}" class="input" aria-label="To"><button class="btn btn-secondary btn-sm">Show</button></form>
            <a href="{{ request()->fullUrlWithQuery(['pdf' => 1]) }}" target="_blank" class="btn btn-secondary btn-sm"><x-icon name="file-text"/> PDF</a>
            @can('collections.manage')<form method="POST" action="{{ route('collections.email', $c) }}?from={{ $st['from']->toDateString() }}&to={{ $st['to']->toDateString() }}">@csrf<button class="btn btn-secondary btn-sm"><x-icon name="send"/> Email</button></form>@endcan
            @can('payments.receive')<a href="{{ route('payments.create', ['customer' => $c->id]) }}" class="btn btn-primary btn-sm">Receive payment</a>@endcan
        </div>
    </div>
    <div class="stat-row">@foreach (array_column(config('finance.collections.buckets'), 2) as $k => $l)<div class="stat"><div class="stat-label">{{ $l }}</div><div class="stat-value">{{ number_format($st['buckets'][$k] ?? 0, 0) }}</div></div>@endforeach
        <div class="stat {{ $st['closing'] > 0 ? 'stat-bad' : 'stat-ok' }}"><div class="stat-label">Balance</div><div class="stat-value">{{ number_format($st['closing'], 2) }}</div></div></div>
    <div class="product-layout">
        <div class="card"><div class="dt-wrap"><table class="table table-striped table-sm fs-sm">
            <thead><tr><th>Date</th><th>Reference</th><th>Details</th><th class="text-end">Debit</th><th class="text-end">Credit</th><th class="text-end">Balance</th></tr></thead>
            <tbody><tr class="strong"><td>{{ $st['from']->format('d M Y') }}</td><td></td><td>Opening balance</td><td></td><td></td><td class="text-end">{{ number_format($st['opening'], 2) }}</td></tr>
                @foreach ($st['lines'] as $l)<tr><td>{{ $l['date']->format('d M Y') }}</td><td class="mono">{{ $l['ref'] }}</td><td class="wrap">{{ $l['text'] }}</td>
                    <td class="text-end">{{ $l['debit'] ? number_format($l['debit'], 2) : '' }}</td><td class="text-end">{{ $l['credit'] ? number_format($l['credit'], 2) : '' }}</td><td class="text-end">{{ number_format($l['balance'], 2) }}</td></tr>@endforeach
                <tr class="strong"><td>{{ $st['to']->format('d M Y') }}</td><td></td><td>Closing balance</td><td></td><td></td><td class="text-end">{{ number_format($st['closing'], 2) }}</td></tr></tbody></table></div></div>
        <aside class="stack">
            @can('collections.manage')
                <form method="POST" action="{{ route('collections.note', $c) }}" class="card" novalidate>@csrf
                    <div class="card-header"><h2 class="card-title">Log contact</h2></div>
                    <div class="card-body stack-sm">
                        @include('partials.forms.select', ['name' => 'kind', 'label' => 'What', 'options' => \App\Models\CollectionNote::KINDS, 'value' => 'call', 'required' => true])
                        @include('partials.forms.field', ['name' => 'note', 'label' => 'Note', 'type' => 'textarea', 'required' => true, 'maxlength' => 2000])
                        @include('partials.forms.field', ['name' => 'promise_amount', 'label' => 'Promised amount', 'type' => 'number', 'step' => 'any', 'showIf' => 'kind:promise'])
                        @include('partials.forms.field', ['name' => 'promise_date', 'label' => 'Promised by', 'type' => 'date', 'showIf' => 'kind:promise'])
                        @include('partials.forms.field', ['name' => 'next_action_on', 'label' => 'Follow up on', 'type' => 'date', 'hint' => 'Creates a task for the account manager.'])
                    </div><div class="card-footer-bar"><button class="btn btn-primary btn-sm">Save</button></div></form>
            @endcan
            <div class="card"><div class="card-header"><h2 class="card-title">History</h2></div><div class="card-body stack-sm small">
                @forelse ($notes as $n)<div><span class="strong">{{ \App\Models\CollectionNote::KINDS[$n->kind] ?? $n->kind }}</span> · {{ local_datetime($n->created_at) }} · {{ $n->creator?->name ?? 'System' }}
                    @if ($n->kind === 'promise')<span class="badge {{ ['kept' => 'badge-success', 'broken' => 'badge-danger'][$n->promise_status] ?? 'badge-warning' }}">KES {{ number_format((float) $n->promise_amount) }} by {{ $n->promise_date?->format('d M') }} · {{ $n->promise_status }}</span>@endif
                    <div class="muted">{{ $n->note }}</div></div>
                @empty<div class="muted">No contact logged.</div>@endforelse</div></div>
        </aside>
    </div>
@endsection
