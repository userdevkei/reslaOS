@extends('layouts.app')
@section('title', 'Receipts')
@section('content')
    <div class="page-header">
        <div><h1>Receipts</h1><p>Money received, and where it went. Today: @forelse ($today as $t){{ config("finance.payments.methods.{$t->method}") }} KES {{ number_format((float) $t->s, 2) }} ({{ $t->n }})@if (! $loop->last) · @endif @empty none yet @endforelse · on account KES {{ number_format($onAccount, 2) }}</p></div>
        <div class="header-actions">
            <a href="{{ route('payments.mpesa') }}" class="btn btn-secondary btn-sm">M-Pesa to match @if ($unmatched)<span class="badge badge-warning">{{ $unmatched }}</span>@endif</a>
            @can('payments.receive')<a href="{{ route('payments.create') }}" class="btn btn-primary btn-sm"><x-icon name="plus"/> Receive payment</a>@endcan
        </div>
    </div>
    <div class="card">
        <form id="pay-filters" class="filters-inline" data-auto-submit><div class="form-group"><label class="label" for="flt_show">Show</label>
            <select id="flt_show" name="show"><option value="all">All</option><option value="today">Today</option><option value="unapplied">With money on account</option><option value="reversed">Reversed</option></select></div></form>
        <div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable data-ajax="{{ route('payments.data') }}" data-filter-form="#pay-filters">
            <thead><tr><th data-data="number">Receipt</th><th data-data="customer" data-orderable="false">Customer</th><th data-data="date">Date</th><th data-data="method">Method</th>
                <th data-data="amount" data-class="text-end">Amount</th><th data-data="status">Status</th><th data-data="actions" data-orderable="false" data-searchable="false" data-class="text-end"></th></tr></thead><tbody></tbody></table></div>
    </div>
@endsection
