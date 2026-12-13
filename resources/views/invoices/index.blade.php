@extends('layouts.app')
@section('title', 'Invoices')
@section('content')
    <div class="page-header">
        <div><h1>Invoices</h1><p>Tax invoices are issued automatically for every delivery note and sent to KRA eTIMS. Outstanding: <span class="strong">KES {{ number_format($outstanding, 2) }}</span>.</p></div>
        <div class="header-actions">@can('payments.receive')<a href="{{ route('payments.create') }}" class="btn btn-primary btn-sm"><x-icon name="plus"/> Receive payment</a>@endcan</div>
    </div>
    <div class="card">
        <form id="inv-filters" class="filters-inline" data-auto-submit>
            <div class="form-group"><label class="label" for="flt_show">Show</label>
                <select id="flt_show" name="show"><option value="all">All</option><option value="unpaid">Unpaid ({{ $counts['unpaid'] }})</option><option value="overdue">Overdue ({{ $counts['overdue'] }})</option>
                    <option value="etims">eTIMS to sort ({{ $counts['etims'] }})</option><option value="credit">Credit notes{{ $counts['credit'] ? ' (' . $counts['credit'] . ' to approve)' : '' }}</option></select></div>
        </form>
        <div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable data-ajax="{{ route('invoices.data') }}" data-filter-form="#inv-filters">
            <thead><tr><th data-data="number">Number</th><th data-data="customer" data-orderable="false">Customer</th><th data-data="date">Date</th><th data-data="due">Due</th>
                <th data-data="total" data-class="text-end">Total</th><th data-data="balance" data-class="text-end">Balance</th><th data-data="status">Status</th><th data-data="etims">eTIMS</th>
                <th data-data="actions" data-orderable="false" data-searchable="false" data-class="text-end"></th></tr></thead><tbody></tbody></table></div>
    </div>
@endsection
