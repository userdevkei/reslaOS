@extends('layouts.app')
@section('title', $customer->name)

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('customers.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to customers</a>
            <h1>{{ $customer->name }} {!! $customer->statusBadge() !!}</h1>
            <p><span class="mono">{{ $customer->code }}</span> · {{ $customer->typeLabel() }} · {{ $customer->termsLabel() }}@if ($customer->kra_pin) · PIN <span class="mono">{{ $customer->kra_pin }}</span>@endif</p>
        </div>
        <div class="header-actions">
            @can('quotations.create')
                @if ($customer->status !== 'blocked')<a href="{{ route('quotations.create', ['customer' => $customer->id]) }}" class="btn btn-primary btn-sm"><x-icon name="plus"/> New quotation</a>@endif
            @endcan
            @can('customers.hold')
                <details class="inline-pop">
                    <summary class="btn btn-secondary btn-sm">Account status</summary>
                    <form method="POST" action="{{ route('customers.status', $customer) }}" class="inline-pop-body stack-sm">
                        @csrf
                        <select name="status" aria-label="Status" class="input">
                            @foreach (\App\Models\Customer::STATUSES as $v => [$l])<option value="{{ $v }}" @selected($customer->status === $v)>{{ $l }}</option>@endforeach
                        </select>
                        <input type="text" name="reason" class="input" maxlength="255" placeholder="Reason (required for hold / block)" value="{{ $customer->status_reason }}" aria-label="Reason">
                        <button type="submit" class="btn btn-primary btn-sm">Save status</button>
                    </form>
                </details>
            @endcan
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>
    @endif
    @if ($customer->status !== 'active')
        <div class="notice notice-warning"><x-icon name="alert"/><span><span class="strong">{{ \App\Models\Customer::STATUSES[$customer->status][0] }}:</span> {{ $customer->status_reason }}.
            {{ $customer->status === 'blocked' ? 'No quotations or orders.' : 'Quotations allowed; orders cannot be confirmed.' }}</span></div>
    @endif

    <nav class="tabs" aria-label="Customer sections">
        @foreach ($tabs as $key => [$label, $icon])
            <a href="{{ route('customers.show', [$customer, $key]) }}" class="tab {{ $tab === $key ? 'active' : '' }}" @if ($tab === $key) aria-current="page" @endif><x-icon :name="$icon"/> {{ $label }}</a>
        @endforeach
    </nav>

    <div class="product-layout">
        <div class="stack">@include('customers.tabs.' . $tab)</div>

        <aside class="stack">
            <div class="card">
                <div class="card-header"><h2 class="card-title">Account</h2></div>
                <div class="card-body">
                    <dl class="kv">
                        <dt>Terms</dt><dd>{{ $customer->isCredit() ? 'Credit, ' . $customer->credit_days . ' days' : 'Cash' }}</dd>
                        @if ($customer->isCredit())
                            <dt>Credit limit</dt><dd>KES {{ number_format((float) $customer->credit_limit, 2) }}</dd>
                            <dt>Open orders</dt><dd>KES {{ number_format($exposure, 2) }}</dd>
                            <dt>Available</dt><dd class="{{ $exposure > (float) $customer->credit_limit ? 'text-danger strong' : 'strong' }}">KES {{ number_format((float) $customer->credit_limit - $exposure, 2) }}</dd>
                        @else
                            <dt>Open orders</dt><dd>KES {{ number_format($exposure, 2) }}</dd>
                        @endif
                        <dt>Price list</dt><dd>{{ $customer->priceList?->name ?? 'Default prices' }}</dd>
                        <dt>Branch</dt><dd>{{ $customer->branch?->name ?? '—' }}</dd>
                        <dt>Manager</dt><dd>{{ $customer->accountManager?->name ?? '—' }}</dd>
                        <dt>Contact</dt><dd>{{ $customer->phone ?? '—' }}@if ($customer->email)<div class="muted small">{{ $customer->email }}@if ($sup = \App\Models\EmailSuppression::activeFor($customer->email)) {!! $sup->badge() !!}@endif</div>@endif</dd>
                        <dt>Consent</dt><dd>{{ collect(['SMS' => $customer->consent_sms, 'WhatsApp' => $customer->consent_whatsapp, 'Email' => $customer->consent_email])->filter()->keys()->implode(', ') ?: 'None' }}</dd>
                        <dt>Party</dt><dd>@can('parties.view')<a href="{{ route('parties.show', $party) }}">{{ $party->display_name }}</a>@else{{ $party->display_name }}@endcan</dd>
                        <dt>Since</dt><dd>{{ local_datetime($customer->created_at) }}@if ($customer->creator)<div class="muted small">by {{ $customer->creator->name }}</div>@endif</dd>
                    </dl>
                </div>
            </div>
        </aside>
    </div>
@endsection
