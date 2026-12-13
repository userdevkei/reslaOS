@extends('layouts.app')
@section('title', 'New supplier')

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('suppliers.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to suppliers</a>
            <h1>New supplier</h1>
            <p>Saved as a draft. Next: upload the onboarding documents and submit it for approval.</p>
        </div>
    </div>

    @error('duplicates')
        <div class="alert alert-error" role="alert"><x-icon name="alert"/><span>{{ $message }}</span></div>
    @enderror

    <form method="POST" action="{{ route('suppliers.store') }}" class="stack form-narrow" data-loading novalidate autocomplete="off">
        @csrf
        <div id="party-dupes" aria-live="polite">
            @include('parties.partials.duplicates', ['candidates' => $candidates, 'selectable' => true])
        </div>

        @include('suppliers.partials.form')

        <div class="card">
            <div class="card-header"><h2 class="card-title">Main contact</h2><span class="muted small">Optional — more contacts can be added later.</span></div>
            <div class="card-body">
                <div class="form-grid">
                    @include('partials.forms.field', ['name' => 'contact_name', 'label' => 'Name', 'maxlength' => 120])
                    @include('partials.forms.field', ['name' => 'contact_title', 'label' => 'Role', 'maxlength' => 80, 'placeholder' => 'Sales, Accounts…'])
                    @include('partials.forms.field', ['name' => 'contact_phone', 'label' => 'Phone', 'type' => 'tel'])
                    @include('partials.forms.field', ['name' => 'contact_email', 'label' => 'Email', 'type' => 'email', 'maxlength' => 150])
                </div>
            </div>
        </div>

        <div class="form-actions">
            <a href="{{ route('suppliers.index') }}" class="btn btn-secondary btn-sm">Cancel</a>
            <button type="submit" class="btn btn-primary btn-sm" data-loading-text="Saving…"><x-icon name="check"/> Save draft</button>
        </div>
    </form>
@endsection

@push('scripts')
    @include('parties.partials.check-script', ['target' => '#party-dupes', 'selectable' => true, 'fields' => ['display_name', 'legal_name', 'kra_pin', 'phone', 'email', 'contact_phone' => 'phone', 'contact_email' => 'email']])
@endpush
