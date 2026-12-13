@extends('layouts.app')
@section('title', $supplier->name)

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('suppliers.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to suppliers</a>
            <h1>{{ $supplier->name }} {!! $supplier->statusBadge() !!}</h1>
            <p><span class="mono">{{ $supplier->code }}</span> · {{ \App\Models\Supplier::TYPES[$supplier->type] ?? $supplier->type }}@if ($supplier->kra_pin) · PIN <span class="mono">{{ $supplier->kra_pin }}</span>@endif</p>
        </div>
        <div class="header-actions">
            @if ($supplier->canTransact())
                @can('purchase_orders.create')<a href="{{ route('purchase-orders.create', ['supplier' => $supplier->id]) }}" class="btn btn-primary btn-sm"><x-icon name="plus"/> New LPO</a>@endcan
            @endif
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert-error" role="alert">
            <x-icon name="alert"/>
            <span>@foreach (array_unique($errors->all()) as $message){{ $message }}@if (! $loop->last)<br>@endif @endforeach</span>
        </div>
    @endif

    @if ($issues && in_array($supplier->status, ['draft', 'pending', 'approved'], true))
        <div class="notice">
            <x-icon name="alert"/>
            <span><span class="strong">{{ $supplier->status === 'draft' ? 'Before it can be submitted:' : 'Compliance:' }}</span> {{ implode('; ', $issues) }}.
                @if ($tab !== 'documents')<a href="{{ route('suppliers.show', [$supplier, 'documents']) }}">Upload documents</a>@endif</span>
        </div>
    @endif

    <nav class="tabs" aria-label="Supplier sections">
        @foreach ($tabs as $key => [$label, $icon])
            @continue($key === 'history' && ! auth()->user()->can('audit.view'))
            <a href="{{ route('suppliers.show', [$supplier, $key]) }}" class="tab {{ $tab === $key ? 'active' : '' }}" @if ($tab === $key) aria-current="page" @endif>
                <x-icon :name="$icon"/> {{ $label }}
            </a>
        @endforeach
    </nav>

    <div class="product-layout">
        <div class="stack">
            @include('suppliers.tabs.' . $tab)
        </div>

        <aside class="stack">
            @include('workflow.panel', ['subject' => $supplier, 'workflow' => 'supplier_onboarding'])

            <div class="card">
                <div class="card-body">
                    <dl class="kv">
                        <dt>Category</dt><dd>{{ \App\Models\Supplier::CATEGORIES[$supplier->category] ?? '—' }}</dd>
                        <dt>Terms</dt><dd>{{ $supplier->currency }} · {{ $supplier->payment_terms_days }} days</dd>
                        <dt>Lead time</dt><dd>{{ $supplier->lead_time_days !== null ? $supplier->lead_time_days . ' days' : '—' }}</dd>
                        <dt>VAT</dt><dd>{{ $supplier->vat_registered ? 'Registered' : 'Not registered' }}</dd>
                        <dt>Rating</dt><dd>{{ $supplier->rating !== null ? number_format($supplier->rating / 20, 1) . ' / 5' : '—' }}</dd>
                        <dt>Contact</dt><dd>{{ $supplier->contact_person ?? '—' }}@if ($supplier->phone)<div class="muted small">{{ $supplier->phone }}</div>@endif</dd>
                        @can('suppliers.bank')
                            <dt>Bank</dt><dd>{{ $supplier->bank_name ?? '—' }}@if ($supplier->maskedAccount())<div class="muted small mono">{{ $supplier->maskedAccount() }}</div>@endif</dd>
                        @endcan
                        <dt>Party</dt><dd>@can('parties.view')<a href="{{ route('parties.show', $party) }}">{{ $party->display_name }}</a>@else{{ $party->display_name }}@endcan</dd>
                        <dt>Created</dt><dd>{{ local_datetime($supplier->created_at) }}@if ($supplier->creator)<div class="muted small">by {{ $supplier->creator->name }}</div>@endif</dd>
                        @if ($supplier->approved_at)
                            <dt>Approved</dt><dd>{{ local_datetime($supplier->approved_at) }}@if ($supplier->approver)<div class="muted small">by {{ $supplier->approver->name }}</div>@endif</dd>
                        @endif
                        <dt>ID</dt><dd class="mono">{{ $supplier->id }}</dd>
                    </dl>
                </div>
            </div>
        </aside>
    </div>
@endsection
