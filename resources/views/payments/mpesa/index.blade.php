@extends('layouts.app')
@section('title', 'M-Pesa')

@section('content')
    <div class="page-header">
        <div>
            <h1>M-Pesa transactions</h1>
            <p>STK push requests and C2B paybill/till receipts. Receipt numbers are unique, so duplicate callbacks never create duplicate payments.</p>
        </div>
        @can('payments.mpesa.request')
            <a href="{{ route('payments.mpesa.create') }}" class="btn btn-primary"><x-icon name="send"/> Request payment</a>
        @endcan
    </div>

    @if (! $connector->enabled)
        <div class="notice"><x-icon name="alert"/><span>The M-Pesa connector is disabled. @can('integrations.manage')<a href="{{ route('integrations.edit', 'daraja') }}">Configure it</a> (the mock driver works without Safaricom credentials).@endcan</span></div>
    @elseif ($connector->isMock())
        <div class="notice"><x-icon name="alert"/><span>Mock driver: no money moves. Use “Simulate callback” on a transaction to complete it.</span></div>
    @endif

    <div class="card">
        <form id="mpesa-filters" class="filters-inline" data-auto-submit>
            <div class="form-group">
                <label class="label" for="status">Status</label>
                <select id="status" name="status">
                    <option value="">All</option><option value="pending">Pending</option><option value="completed">Completed</option><option value="failed">Failed</option><option value="cancelled">Cancelled</option>
                </select>
            </div>
            <div class="form-group">
                <label class="label" for="type">Type</label>
                <select id="type" name="type"><option value="">All</option><option value="stk">STK push</option><option value="c2b">C2B (paybill / till)</option></select>
            </div>
        </form>
        <div class="dt-wrap">
            <table class="table table-striped table-sm fs-sm" data-datatable data-ajax="{{ route('payments.mpesa.data') }}" data-filter-form="#mpesa-filters" data-order='[[0,"desc"]]'>
                <thead>
                    <tr>
                        <th data-data="when">Date</th>
                        <th data-data="type">Type</th>
                        <th data-data="phone">Phone / payer</th>
                        <th data-data="amount" data-class="text-end">Amount</th>
                        <th data-data="reference">Reference</th>
                        <th data-data="receipt">Receipt</th>
                        <th data-data="status">Status</th>
                        <th data-data="by" data-orderable="false">By</th>
                        <th data-data="actions" data-orderable="false" data-searchable="false" data-class="text-end"></th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
@endsection
