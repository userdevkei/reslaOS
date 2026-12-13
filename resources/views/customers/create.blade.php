@extends('layouts.app')
@section('title', 'New customer')

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('customers.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to customers</a>
            <h1>New customer</h1>
            <p>New accounts start on cash terms. Credit is requested from the account's Credit tab and approved separately.</p>
        </div>
    </div>

    @error('duplicates')<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>{{ $message }}</span></div>@enderror
    @error('party_id')<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>{{ $message }}</span></div>@enderror

    <form method="POST" action="{{ route('customers.store') }}" class="stack form-narrow" data-loading novalidate autocomplete="off">
        @csrf
        <div id="party-dupes" aria-live="polite">@include('parties.partials.duplicates', ['candidates' => $candidates, 'selectable' => true])</div>
        @include('customers.partials.form')
        <div class="form-actions">
            <a href="{{ route('customers.index') }}" class="btn btn-secondary btn-sm">Cancel</a>
            <button type="submit" class="btn btn-primary btn-sm" data-loading-text="Saving…"><x-icon name="check"/> Create customer</button>
        </div>
    </form>
@endsection

@push('scripts')
    @include('parties.partials.check-script', ['target' => '#party-dupes', 'selectable' => true, 'fields' => ['display_name', 'legal_name', 'first_name', 'last_name', 'kra_pin', 'phone', 'email']])
@endpush
