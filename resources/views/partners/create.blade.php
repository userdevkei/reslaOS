@extends('layouts.app')
@section('title', 'New partner')

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('partners.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to partners</a>
            <h1>New partner</h1>
            <p>Starts as a prospect. Activate it once the agreement is in place and its supplier record is approved.</p>
        </div>
    </div>
    @error('duplicates')<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>{{ $message }}</span></div>@enderror
    <form method="POST" action="{{ route('partners.store') }}" class="stack form-narrow" data-loading novalidate autocomplete="off">
        @csrf
        <div id="party-dupes" aria-live="polite">@include('parties.partials.duplicates', ['candidates' => $candidates, 'selectable' => true])</div>
        @include('partners.partials.form')
        <div class="form-actions"><a href="{{ route('partners.index') }}" class="btn btn-secondary btn-sm">Cancel</a><button type="submit" class="btn btn-primary btn-sm"><x-icon name="check"/> Create</button></div>
    </form>
@endsection

@push('scripts')
    @include('parties.partials.check-script', ['target' => '#party-dupes', 'selectable' => true, 'fields' => ['display_name', 'legal_name', 'kra_pin', 'phone', 'email']])
@endpush
