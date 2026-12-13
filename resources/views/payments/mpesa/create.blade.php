@extends('layouts.app')
@section('title', 'Request M-Pesa payment')

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('payments.mpesa.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to M-Pesa</a>
            <h1>Request M-Pesa payment</h1>
            <p>The customer receives a prompt on their phone and confirms with their M-Pesa PIN.</p>
        </div>
    </div>

    @if (! $connector->enabled)
        <div class="notice"><x-icon name="alert"/><span>The M-Pesa connector is disabled, so requests will be refused.</span></div>
    @elseif ($connector->isLive())
        <div class="notice"><x-icon name="alert"/><span><strong>Live environment:</strong> real money will be requested.</span></div>
    @endif

    <form method="POST" action="{{ route('payments.mpesa.store') }}" class="card form-narrow" data-loading novalidate>
        @csrf
        <div class="card-body">
            <div class="form-grid">
                @include('partials.forms.field', ['name' => 'phone', 'label' => 'Customer phone (Safaricom)', 'type' => 'tel', 'required' => true, 'placeholder' => '0712 345 678'])
                @include('partials.forms.field', ['name' => 'amount', 'label' => 'Amount (KES)', 'type' => 'number', 'required' => true, 'hint' => 'Whole shillings, 1 – 250,000.'])
                @include('partials.forms.field', ['name' => 'reference', 'label' => 'Account reference', 'required' => true, 'maxlength' => 12, 'placeholder' => 'INV-00123', 'hint' => 'Shown to the customer; max 12 characters.'])
                @include('partials.forms.field', ['name' => 'description', 'label' => 'Description', 'maxlength' => 13, 'placeholder' => 'Parts order', 'hint' => 'Max 13 characters.'])
            </div>
        </div>
        <div class="card-body form-actions mt-0">
            <a href="{{ route('payments.mpesa.index') }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary" data-loading-text="Sending prompt…"><x-icon name="send"/> Send payment prompt</button>
        </div>
    </form>
@endsection
