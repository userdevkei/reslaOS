@extends('layouts.app')
@section('title', 'New quotation')

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('quotations.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to quotations</a>
            <h1>New quotation</h1>
            <p>Choose the customer first — prices come from their price list. Lines are added on the next screen.</p>
        </div>
    </div>
    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif

    <form method="POST" action="{{ route('quotations.store') }}" class="stack form-narrow" data-loading data-quote-form novalidate autocomplete="off">
        @csrf
        <div class="card"><div class="card-body">@include('quotations.partials.header-fields')</div></div>
        <div class="form-actions">
            <a href="{{ route('quotations.index') }}" class="btn btn-secondary btn-sm">Cancel</a>
            <button type="submit" class="btn btn-primary btn-sm" data-loading-text="Creating…"><x-icon name="check"/> Create and add lines</button>
        </div>
    </form>
@endsection

@push('scripts')@include('quotations.partials.script')@endpush
