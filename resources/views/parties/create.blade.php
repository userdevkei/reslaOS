@extends('layouts.app')
@section('title', 'New party')

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('parties.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to parties</a>
            <h1>New party</h1>
            <p>Check the duplicate warning before saving — one organisation should have one record.</p>
        </div>
    </div>

    @error('duplicates')
        <div class="alert alert-error" role="alert"><x-icon name="alert"/><span>{{ $message }}</span></div>
    @enderror

    <form method="POST" action="{{ route('parties.store') }}" class="stack form-narrow" data-loading novalidate autocomplete="off">
        @csrf
        <div id="party-dupes" aria-live="polite">@include('parties.partials.duplicates', ['candidates' => $candidates, 'selectable' => false])</div>
        <div class="card"><div class="card-body">@include('parties.partials.form')</div></div>
        <div class="form-actions">
            <a href="{{ route('parties.index') }}" class="btn btn-secondary btn-sm">Cancel</a>
            <button type="submit" class="btn btn-primary btn-sm" data-loading-text="Saving…"><x-icon name="check"/> Create</button>
        </div>
    </form>
@endsection

@push('scripts')
    @include('parties.partials.check-script', ['target' => '#party-dupes', 'fields' => ['display_name', 'legal_name', 'first_name', 'last_name', 'kra_pin', 'phone', 'email']])
@endpush
