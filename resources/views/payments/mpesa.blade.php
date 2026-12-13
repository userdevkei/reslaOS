@extends('layouts.app')
@section('title', 'M-Pesa to match')
@section('content')
    <div class="page-header"><div><a href="{{ route('payments.index') }}" class="back-link"><x-icon name="arrow-left"/> Receipts</a><h1>M-Pesa payments not yet receipted</h1>
        <p>Paybill payments with an invoice number or customer code as the account number are receipted automatically every 5 minutes. These need a person to decide.</p></div></div>
    <div class="card"><div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable>
        <thead><tr><th>Received</th><th>M-Pesa code</th><th>Payer</th><th>Phone</th><th>Account ref.</th><th class="text-end">Amount</th><th data-orderable="false"></th></tr></thead>
        <tbody>@foreach ($rows as $t)<tr><td data-order="{{ ($t->transaction_time ?? $t->created_at)->format('YmdHis') }}">{{ local_datetime($t->transaction_time ?? $t->created_at) }}</td><td class="mono">{{ $t->mpesa_receipt }}</td>
            <td>{{ $t->payer_name ?? '—' }}</td><td class="small">{{ $t->phone }}</td><td class="mono">{{ $t->account_reference }}</td><td class="text-end">{{ number_format((float) ($t->paid_amount ?? $t->amount), 2) }}</td>
            <td class="text-end">@can('payments.receive')<a href="{{ route('payments.create', ['mpesa' => $t->id]) }}" class="btn btn-primary btn-sm">Receipt to customer</a>@endcan</td></tr>@endforeach</tbody></table></div></div>
@endsection
