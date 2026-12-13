@extends('layouts.app')
@section('title', 'Receive payment')
@section('content')
    <div class="page-header"><div><a href="{{ route('payments.index') }}" class="back-link"><x-icon name="arrow-left"/> Receipts</a><h1>Receive payment</h1>
        <p>Choose the customer first to see their unpaid invoices.</p></div></div>
    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif
    @if (! $customer)
        <form method="GET" class="card"><div class="card-body form-grid">
            <div class="form-group"><label class="label" for="pc">Customer</label><select id="pc" name="customer" data-remote="{{ route('customers.search') }}" data-placeholder="Name, code, phone…" onchange="this.form.submit()"><option value="">Name, code, phone…</option></select></div>
            @if ($tx)<input type="hidden" name="mpesa" value="{{ $tx->id }}"><div class="small">M-Pesa {{ $tx->mpesa_receipt }} · KES {{ number_format((float) ($tx->paid_amount ?? $tx->amount), 2) }} · {{ $tx->payer_name }} {{ $tx->phone }} · ref "{{ $tx->account_reference }}"</div>@endif
        </div></form>
    @else
        <form method="POST" action="{{ route('payments.store') }}" id="pay-form" data-loading novalidate>@csrf
            <input type="hidden" name="customer_id" value="{{ $customer->id }}">@if ($tx)<input type="hidden" name="mpesa_transaction_id" value="{{ $tx->id }}">@endif
            <div class="product-layout">
                <div class="card"><div class="card-header"><h2 class="card-title">{{ $customer->name }} <span class="muted small mono">{{ $customer->code }}</span></h2>
                    <a href="{{ route('payments.create') }}" class="btn btn-ghost btn-sm">Change customer</a></div>
                    <div class="card-body">
                        <div class="segmented mb-1">@foreach (['auto' => 'Oldest invoices first', 'manual' => 'Choose invoices', 'none' => 'Keep on account'] as $k => $l)<label class="seg-radio"><input type="radio" name="mode" value="{{ $k }}" @checked(old('mode', 'auto') === $k)> {{ $l }}</label>@endforeach</div>
                        <div class="dt-wrap"><table class="table table-striped table-sm fs-sm">
                            <thead><tr><th>Invoice</th><th>Date</th><th>Due</th><th class="text-end">Balance</th><th data-show-if="mode:manual">Allocate</th></tr></thead>
                            <tbody>@forelse ($open as $i)<tr><td><a href="{{ route('invoices.show', $i) }}">{{ $i->number }}</a></td><td>{{ $i->invoice_date->format('d M Y') }}</td>
                                <td class="{{ $i->daysOverdue() ? 'text-danger' : '' }}">{{ $i->due_date?->format('d M Y') }}</td><td class="text-end">{{ number_format((float) $i->balance, 2) }}</td>
                                <td data-show-if="mode:manual"><input type="number" step="any" min="0" max="{{ (float) $i->balance }}" name="alloc[{{ $i->id }}]" value="{{ old("alloc.{$i->id}") }}" class="input" style="max-width:130px" aria-label="Allocate"></td></tr>
                            @empty<tr><td colspan="5" class="muted small">No unpaid invoices — the payment will be held on account.</td></tr>@endforelse</tbody></table></div>
                    </div></div>
                <aside class="card"><div class="card-header"><h2 class="card-title">Payment</h2></div><div class="card-body stack-sm">
                    @include('partials.forms.select', ['name' => 'method', 'label' => 'Method', 'options' => config('finance.payments.methods'), 'value' => old('method', $tx ? 'mpesa' : 'cash'), 'required' => true])
                    @include('partials.forms.field', ['name' => 'amount', 'label' => 'Amount (KES)', 'type' => 'number', 'step' => 'any', 'value' => old('amount', $tx ? (float) ($tx->paid_amount ?? $tx->amount) : null), 'required' => true])
                    @include('partials.forms.field', ['name' => 'received_on', 'label' => 'Received on', 'type' => 'date', 'value' => old('received_on', ($tx?->transaction_time ?? today())->toDateString()), 'required' => true])
                    @include('partials.forms.field', ['name' => 'reference', 'label' => 'Reference', 'value' => old('reference', $tx?->mpesa_receipt), 'maxlength' => 60, 'placeholder' => 'M-Pesa code, cheque no., bank ref.'])
                    @include('partials.forms.field', ['name' => 'notes', 'label' => 'Notes', 'maxlength' => 500])
                </div><div class="card-footer-bar"><button class="btn btn-primary btn-sm"><x-icon name="check"/> Post receipt</button></div></aside>
            </div>
        </form>
    @endif
@endsection
