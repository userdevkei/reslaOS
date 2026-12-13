@extends('layouts.app')
@section('title', 'M-Pesa transaction')

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('payments.mpesa.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to M-Pesa</a>
            <h1>{{ format_money($tx->paid_amount ?? $tx->amount) }} · {{ $tx->phone ?? 'Unknown phone' }}</h1>
            <p>{{ strtoupper($tx->type) }} · {{ local_datetime($tx->created_at) }} · {{ $tx->environment }}</p>
        </div>
        <span class="badge badge-{{ $tx->statusTone() }}">{{ ucfirst($tx->status) }}</span>
    </div>

    @if ($tx->status === 'pending')
        <div class="notice" data-auto-refresh="5000" data-auto-refresh-max="24"><x-icon name="clock"/><span>Waiting for the customer to enter their PIN. This page refreshes automatically.</span></div>
    @endif

    <div class="grid grid-2">
        <div class="stack">
            <div class="card">
                <div class="card-header"><h2 class="card-title">Transaction</h2></div>
                <div class="card-body">
                    <dl class="kv">
                        <dt>Status</dt><dd><span class="badge badge-{{ $tx->statusTone() }}">{{ ucfirst($tx->status) }}</span></dd>
                        <dt>Result</dt><dd>{{ $tx->result_desc ?? '—' }}@if ($tx->result_code !== null) <span class="muted small">(code {{ $tx->result_code }})</span>@endif</dd>
                        <dt>Requested</dt><dd>{{ format_money($tx->amount) }}</dd>
                        <dt>Paid</dt><dd>{{ $tx->paid_amount !== null ? format_money($tx->paid_amount) : '—' }}</dd>
                        <dt>M-Pesa receipt</dt><dd class="mono">{{ $tx->mpesa_receipt ?? '—' }}</dd>
                        <dt>Account reference</dt><dd>{{ $tx->account_reference ?? '—' }}</dd>
                        <dt>Description</dt><dd>{{ $tx->description ?? '—' }}</dd>
                        <dt>Payer</dt><dd>{{ $tx->payer_name ?? '—' }}</dd>
                        <dt>Paid at</dt><dd>{{ local_datetime($tx->transaction_time) }}</dd>
                        <dt>Short code</dt><dd class="mono">{{ $tx->shortcode ?? '—' }}</dd>
                        <dt>Checkout request</dt><dd class="mono break-all">{{ $tx->checkout_request_id ?? '—' }}</dd>
                        <dt>Requested by</dt><dd>{{ $tx->initiator?->name ?? ($tx->apiClient ? 'API: ' . $tx->apiClient->name : ($tx->type === 'c2b' ? 'Customer (C2B)' : '—')) }}</dd>
                    </dl>
                </div>
            </div>
            @if ($tx->raw_callback)
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Callback from M-Pesa</h2></div>
                    <div class="card-body"><pre class="code-block">{{ json_encode($tx->raw_callback, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre></div>
                </div>
            @endif
        </div>

        @if ($tx->status === 'pending' && $tx->type === 'stk')
            @can('payments.mpesa.request')
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Actions</h2></div>
                    <div class="card-body stack">
                        @if ($tx->driver === 'mock')
                            <p class="hint mb-0">Mock driver: run a Safaricom-shaped callback through the real handler.</p>
                            <form method="POST" action="{{ route('payments.mpesa.simulate', $tx) }}">
                                @csrf
                                <input type="hidden" name="success" value="1">
                                <button type="submit" class="btn btn-primary btn-block"><x-icon name="check"/> Simulate successful payment</button>
                            </form>
                            <form method="POST" action="{{ route('payments.mpesa.simulate', $tx) }}">
                                @csrf
                                <input type="hidden" name="success" value="0">
                                <button type="submit" class="btn btn-ghost-danger btn-block"><x-icon name="x"/> Simulate customer cancel</button>
                            </form>
                        @else
                            <p class="hint mb-0">No callback yet? Ask Safaricom for the outcome.</p>
                            <form method="POST" action="{{ route('payments.mpesa.refresh', $tx) }}" data-loading>
                                @csrf
                                <button type="submit" class="btn btn-secondary btn-block" data-loading-text="Checking…"><x-icon name="refresh"/> Check status with Safaricom</button>
                            </form>
                        @endif
                    </div>
                </div>
            @endcan
        @endif
    </div>
@endsection
