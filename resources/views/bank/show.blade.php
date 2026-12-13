@extends('layouts.app')
@section('title', $account->name)
@section('content')
    <div class="page-header">
        <div><a href="{{ route('bank.index') }}" class="back-link"><x-icon name="arrow-left"/> Accounts</a><h1>{{ $account->name }}</h1>
            <p>{{ trim($account->bank_name . ' ' . $account->account_no) }} · receipts: {{ collect($account->methods)->map(fn ($m) => config('finance.payments.methods.' . $m, $m))->implode(', ') }}{{ $account->is_active ? '' : ' · inactive' }}</p></div>
        <div class="header-actions">
            @can('bank.reconcile')
                <form method="POST" action="{{ route('bank.auto', $account) }}">@csrf<button class="btn btn-secondary btn-sm"><x-icon name="refresh"/> Auto-match</button></form>
                <details class="inline-pop"><summary class="btn btn-primary btn-sm"><x-icon name="upload"/> Import statement</summary>
                    <form method="POST" action="{{ route('bank.import', $account) }}" enctype="multipart/form-data" class="inline-pop-body">@csrf
                        <div class="form-group"><label class="label">Statement (xlsx / csv)</label><input type="file" name="file" class="input" accept=".xlsx,.xls,.csv" required>
                            <span class="hint">Bank export or M-Pesa statement. Lines already imported are skipped. <a href="{{ route('bank.template') }}">Template</a></span></div>
                        <button class="btn btn-primary btn-sm mt-1">Import and match</button></form></details>
            @endcan
            @can('bank.manage')<details class="inline-pop inline-pop-wide"><summary class="btn btn-ghost btn-sm"><x-icon name="edit"/> Edit</summary>
                <form method="POST" action="{{ route('bank.update', $account) }}" class="inline-pop-body" novalidate>@csrf @method('PUT')
                    @include('bank.partials.account-form', ['a' => $account, 'branches' => \App\Models\Branch::where('is_active', true)->orderBy('name')->pluck('name', 'id'), 'methods' => config('finance.payments.methods')])</form></details>@endcan
        </div>
    </div>

    <div class="stat-row">
        <div class="stat"><div class="stat-label">Statement balance{{ $summary['statement_date'] ? ' · ' . $summary['statement_date']->format('d M') : '' }}</div><div class="stat-value">{{ $summary['statement_balance'] !== null ? number_format((float) $summary['statement_balance'], 2) : '—' }}</div></div>
        <div class="stat {{ $summary['unmatched_in'] > 0 ? 'stat-bad' : '' }}"><div class="stat-label">Money in not receipted</div><div class="stat-value">{{ number_format($summary['unmatched_in'], 2) }}</div></div>
        <div class="stat"><div class="stat-label">Money out not cleared</div><div class="stat-value">{{ number_format($summary['unmatched_out'], 2) }}</div></div>
        <div class="stat {{ $summary['transit_count'] ? 'stat-bad' : '' }}"><div class="stat-label">Receipts not on a statement ({{ $summary['transit_count'] }})</div><div class="stat-value">{{ number_format($summary['transit'], 2) }}</div></div>
    </div>

    <div class="tabs mb-1">@foreach (['unmatched' => 'Unmatched', 'matched' => 'Matched', 'ignored' => 'Cleared', 'all' => 'All'] as $k => $l)<a href="{{ request()->fullUrlWithQuery(['show' => $k]) }}" class="tab {{ $show === $k ? 'active' : '' }}">{{ $l }}</a>@endforeach</div>

    <div class="card mb-1"><div class="card-header"><h2 class="card-title">Statement lines</h2><span class="muted small">{{ $lines->count() }} shown{{ $lines->count() >= 1000 ? ' (latest 1,000)' : '' }}</span></div>
        <div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable data-order='[[1,"desc"]]'>
            <thead><tr><th>Date</th><th>Description</th><th>Reference</th><th data-class="text-end">Amount</th><th data-class="text-end">Balance</th><th>Status</th><th data-orderable="false"></th></tr></thead>
            <tbody>@foreach ($lines as $l)
                <tr><td data-order="{{ $l->txn_date->format('Ymd') }}">{{ $l->txn_date->format('d M Y') }}</td><td class="wrap small">{{ $l->description }}</td><td class="mono small">{{ $l->reference }}</td>
                    <td class="{{ $l->amount < 0 ? 'text-danger' : 'strong' }}">{{ number_format((float) $l->amount, 2) }}</td><td class="small">{{ $l->balance !== null ? number_format((float) $l->balance, 2) : '' }}</td>
                    <td class="small wrap">
                        @if ($l->status === 'matched')<span class="badge badge-success">Matched{{ $l->match_method === 'auto' ? ' · auto' : '' }}</span>
                            @foreach ($l->payments as $p)<div><a href="{{ route('payments.show', $p) }}" class="mono">{{ $p->number }}</a> {{ $p->customer?->name }}</div>@endforeach
                        @elseif ($l->status === 'ignored')<span class="badge">Cleared</span> <span class="muted">{{ $l->ignore_reason }}</span>
                        @else<span class="badge badge-warning">Unmatched</span>@endif
                    </td>
                    <td class="text-end">@can('bank.reconcile')
                        @if ($l->status === 'unmatched')
                            @php($cands = $transit->filter(fn ($p) => $l->amount > 0 && abs((float) $p->amount - (float) $l->amount) < 0.01))
                            @if ($l->amount > 0)
                                <details class="inline-pop inline-pop-wide"><summary class="btn btn-primary btn-sm">Match</summary>
                                    <form method="POST" action="{{ route('bank.match', $l) }}" class="inline-pop-body">@csrf
                                        <div class="form-group"><label class="label">Receipts totalling KES {{ number_format((float) $l->amount, 2) }}</label>
                                            <select name="payments[]" class="input input-sm" multiple required>
                                                @foreach ($cands as $p)<option value="{{ $p->id }}">★ {{ $p->number }} · {{ $p->received_on->format('d M') }} · {{ $p->customer?->name }} · {{ number_format((float) $p->amount, 2) }}</option>@endforeach
                                                @foreach ($transit->diffKeys($cands) as $p)<option value="{{ $p->id }}">{{ $p->number }} · {{ $p->received_on->format('d M') }} · {{ $p->customer?->name }} · {{ number_format((float) $p->amount, 2) }}{{ $p->reference ? ' · ' . $p->reference : '' }}</option>@endforeach
                                            </select><span class="hint">★ = same amount. Pick several for a combined deposit.</span></div>
                                        <button class="btn btn-primary btn-sm mt-1">Match</button></form></details>
                                @can('payments.receive')<details class="inline-pop inline-pop-wide"><summary class="btn btn-secondary btn-sm">Receipt</summary>
                                    <form method="POST" action="{{ route('bank.receipt', $l) }}" class="inline-pop-body">@csrf
                                        <div class="form-group"><label class="label">Customer who paid KES {{ number_format((float) $l->amount, 2) }}</label>
                                            <select name="customer_id" data-remote="{{ route('customers.search') }}" data-placeholder="Name, code, phone…" required><option value="">Name, code, phone…</option></select>
                                            <span class="hint">Creates the receipt dated {{ $l->txn_date->format('d M Y') }}, allocates it to the oldest invoices, and matches it here.</span></div>
                                        <button class="btn btn-primary btn-sm mt-1">Receipt and match</button></form></details>@endcan
                            @endif
                            <details class="inline-pop"><summary class="btn btn-ghost btn-sm">Clear</summary>
                                <form method="POST" action="{{ route('bank.ignore', $l) }}" class="inline-pop-body">@csrf
                                    <div class="form-group"><label class="label">Reason</label><select name="reason" class="input input-sm" required>
                                        @foreach (['Bank charges', 'Transfer between own accounts', 'Supplier / expense payment', 'Salary / payroll', 'Cash deposit already receipted', 'Reversal on statement', 'Interest', 'Other'] as $r)<option value="{{ $r }}">{{ $r }}</option>@endforeach</select></div>
                                    <button class="btn btn-secondary btn-sm mt-1">Clear line</button></form></details>
                        @else
                            <form method="POST" action="{{ route('bank.unmatch', $l) }}" class="d-inline" data-confirm="Return this line to unmatched? Its receipts go back to in transit." data-confirm-button="Undo match" data-confirm-tone="primary">@csrf<button class="btn btn-ghost btn-sm">Undo</button></form>
                        @endif
                    @endcan</td></tr>
            @endforeach</tbody></table></div></div>

    <div class="grid grid-2">
        <div class="card"><div class="card-header"><h2 class="card-title">Receipts not yet on a statement</h2><span class="muted small">{{ $transit->count() }}</span></div>
            <div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable data-order='[[1,"asc"]]'>
                <thead><tr><th>Receipt</th><th>Date</th><th>Customer</th><th>Method / ref.</th><th data-class="text-end">Amount</th></tr></thead>
                <tbody>@foreach ($transit as $p)<tr class="{{ $p->received_on->lt(today()->subDays(3)) ? 'text-danger' : '' }}"><td><a href="{{ route('payments.show', $p) }}" class="mono">{{ $p->number }}</a></td>
                    <td data-order="{{ $p->received_on->format('Ymd') }}">{{ $p->received_on->format('d M Y') }}</td><td>{{ $p->customer?->name }}</td><td class="small">{{ config('finance.payments.methods.' . $p->method, $p->method) }} {{ $p->reference }}</td><td>{{ number_format((float) $p->amount, 2) }}</td></tr>@endforeach</tbody></table></div>
            <p class="card-body hint">Red = more than 3 days old: banked late, banked to another account, or not banked.</p></div>
        <div class="card"><div class="card-header"><h2 class="card-title">Imports</h2></div>
            <div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable data-order='[[0,"desc"]]'>
                <thead><tr><th>Imported</th><th>File</th><th>Period</th><th data-class="text-end">Lines</th><th data-class="text-end">Dupes</th><th>By</th></tr></thead>
                <tbody>@foreach ($imports as $i)<tr><td data-order="{{ $i->created_at->format('YmdHis') }}">{{ local_datetime($i->created_at) }}</td><td class="small wrap">{{ $i->filename }}</td>
                    <td class="small">{{ $i->period_from?->format('d M') }} – {{ $i->period_to?->format('d M Y') }}</td><td>{{ $i->lines }}</td><td>{{ $i->duplicates }}</td><td class="small">{{ $i->creator?->name }}</td></tr>@endforeach</tbody></table></div></div>
    </div>
@endsection
