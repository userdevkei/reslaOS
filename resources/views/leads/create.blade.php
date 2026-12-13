@extends('layouts.app')
@section('title', 'New lead')

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('leads.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to leads</a>
            <h1>New lead</h1>
            <p>A "first contact" task is created for the owner, due within {{ config('crm.leads.first_contact_hours') }} hour(s).</p>
        </div>
    </div>
    @error('duplicates')<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>{{ $message }}</span></div>@enderror

    <form method="POST" action="{{ route('leads.store') }}" class="stack form-narrow" data-loading novalidate autocomplete="off">
        @csrf
        @if (request('conversation'))<input type="hidden" name="conversation_id" value="{{ request('conversation') }}">@endif
        <div class="card"><div class="card-body">@include('leads.partials.form')</div></div>
        @error('duplicates')<label class="check small"><input type="checkbox" name="confirm_new" value="1"> Create anyway — it is a different enquiry</label>@enderror
        <div class="form-actions">
            <a href="{{ route('leads.index') }}" class="btn btn-secondary btn-sm">Cancel</a>
            <button type="submit" class="btn btn-primary btn-sm" data-loading-text="Saving…"><x-icon name="check"/> Create lead</button>
        </div>
    </form>
@endsection
