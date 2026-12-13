@extends('layouts.app')
@section('title', 'Bank reconciliation')
@section('content')
    <div class="page-header">
        <div><h1>Bank & M-Pesa reconciliation</h1><p>Import statements, match each line to a receipt, and clear charges and transfers. What is left is what needs explaining.</p></div>
        <div class="header-actions">
            <a href="{{ route('bank.template') }}" class="btn btn-secondary btn-sm"><x-icon name="download"/> Statement template</a>
            @can('bank.manage')<details class="inline-pop inline-pop-wide"><summary class="btn btn-primary btn-sm"><x-icon name="plus"/> Account</summary>
                <form method="POST" action="{{ route('bank.store') }}" class="inline-pop-body" novalidate>@csrf @include('bank.partials.account-form', ['a' => new \App\Models\BankAccount])</form></details>@endcan
        </div>
    </div>
    @if ($accounts->isEmpty())
        <div class="card"><div class="card-body muted"><p>No accounts yet. Add each bank account, the M-Pesa paybill and the cash office, and say which receipt methods land in each.</p></div></div>
    @else
        <div class="card"><div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable>
            <thead><tr><th>Account</th><th>Kind</th><th>Receipts</th><th data-class="text-end">Statement balance</th><th>As at</th><th data-class="text-end">Unmatched in</th><th data-class="text-end">Unmatched out</th><th data-class="text-end">In transit</th><th data-orderable="false"></th></tr></thead>
            <tbody>@foreach ($accounts as $a) @php($s = $summaries[$a->id])
                <tr class="{{ $a->is_active ? '' : 'muted' }}"><td class="strong"><a href="{{ route('bank.show', $a) }}">{{ $a->name }}</a><div class="muted small">{{ trim($a->bank_name . ' ' . $a->account_no) }}</div></td>
                    <td>{{ ['bank' => 'Bank', 'mpesa' => 'M-Pesa', 'cash' => 'Cash'][$a->kind] ?? $a->kind }}</td>
                    <td class="small wrap">{{ collect($a->methods)->map(fn ($m) => $methods[$m] ?? $m)->implode(', ') }}</td>
                    <td>{{ $s['statement_balance'] !== null ? number_format((float) $s['statement_balance'], 2) : '—' }}</td><td class="small">{{ $s['statement_date']?->format('d M Y') ?? 'No import' }}</td>
                    <td class="{{ $s['unmatched_in'] > 0 ? 'text-danger strong' : '' }}">{{ $s['unmatched_in'] ? number_format($s['unmatched_in'], 2) : '' }}</td>
                    <td>{{ $s['unmatched_out'] ? number_format($s['unmatched_out'], 2) : '' }}</td>
                    <td class="{{ $s['transit_count'] ? 'strong' : '' }}">{{ $s['transit'] ? number_format($s['transit'], 2) . ' (' . $s['transit_count'] . ')' : '' }}</td>
                    <td class="text-end"><a href="{{ route('bank.show', $a) }}" class="btn btn-secondary btn-sm">Reconcile</a></td></tr>
            @endforeach</tbody></table></div></div>
    @endif
@endsection
