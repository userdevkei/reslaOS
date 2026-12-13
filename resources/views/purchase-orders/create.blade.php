@extends('layouts.app')
@section('title', 'New LPO')

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('purchase-orders.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to LPOs</a>
            <h1>New LPO</h1>
            <p>Start with the supplier and delivery details; add lines on the next screen.</p>
        </div>
    </div>

    @if ($suppliers->isEmpty())
        <div class="notice"><x-icon name="alert"/><span>No approved suppliers yet — only approved, active suppliers can be put on an LPO.
            @can('suppliers.manage')<a href="{{ route('suppliers.create') }}">Add a supplier</a> and submit it for approval.@else Ask procurement to onboard the supplier.@endcan</span></div>
    @endif

    <form method="POST" action="{{ route('purchase-orders.store') }}" class="stack form-narrow" data-loading novalidate>
        @csrf
        <div class="card">
            <div class="card-header"><h2 class="card-title">LPO details</h2></div>
            <div class="card-body">@include('purchase-orders.partials.header-fields', ['canEdit' => true])</div>
        </div>
        <div class="form-actions">
            <a href="{{ route('purchase-orders.index') }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary" data-loading-text="Creating…"><x-icon name="check"/> Create and add lines</button>
        </div>
    </form>
@endsection
