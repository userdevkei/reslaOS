@extends('layouts.app')
@section('title', 'Quotations')

@section('content')
    <div class="page-header">
        <div>
            <h1>Quotations</h1>
            <p>Priced from the customer's price list, with stock and lead time per line. Customers can accept some lines and leave the rest; only accepted lines become an order.</p>
        </div>
        <div class="header-actions">
            @if ($awaiting)<span class="badge badge-warning">{{ $awaiting }} awaiting price approval</span>@endif
            <a href="{{ route('quotations.open-lines') }}" class="btn btn-sm"><x-icon name="clock"/> Open lines</a>
            @can('quotations.create')<a href="{{ route('quotations.create') }}" class="btn btn-primary btn-sm"><x-icon name="plus"/> New quotation</a>@endcan
        </div>
    </div>

    <div class="card">
        <form id="quote-filters" class="filters-inline" data-auto-submit>
            <div class="form-group">
                <label class="label" for="flt_status">Status</label>
                <select id="flt_status" name="status">
                    <option value="open">Open (draft → partly accepted)</option>
                    <option value="all">All</option>
                    @foreach ($states as $v => $s)<option value="{{ $v }}">{{ $s['label'] }}</option>@endforeach
                </select>
            </div>
            <div class="form-group"><span class="label">&nbsp;</span><label class="check small"><input type="checkbox" name="mine" value="1"> Mine</label></div>
        </form>
        <div class="dt-wrap">
            <table class="table table-striped table-sm fs-sm" data-datatable data-ajax="{{ route('quotations.data') }}" data-filter-form="#quote-filters">
                <thead><tr>
                    <th data-data="number">Quotation</th>
                    <th data-data="customer" data-orderable="false">Customer</th>
                    <th data-data="date">Date</th>
                    <th data-data="valid">Valid until</th>
                    <th data-data="total" data-class="text-end">Total (incl. VAT)</th>
                    <th data-data="status">Status</th>
                    <th data-data="actions" data-orderable="false" data-searchable="false" data-class="text-end">Actions</th>
                </tr></thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
@endsection
