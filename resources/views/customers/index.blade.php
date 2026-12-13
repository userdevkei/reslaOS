@extends('layouts.app')
@section('title', 'Customers')

@section('content')
    <div class="page-header">
        <div>
            <h1>Customers</h1>
            <p>Every account with its contacts, vehicles, prices, credit and history. Search by name, code, PIN, phone or vehicle registration.</p>
        </div>
        <div class="header-actions">
            <a href="{{ route('customers.export') }}" class="btn btn-secondary btn-sm"><x-icon name="download"/> Excel</a>
            @can('customers.manage')
                <details class="inline-pop inline-pop-wide" @if ($errors->has('file')) open @endif><summary class="btn btn-secondary btn-sm"><x-icon name="upload"/> Import</summary>
                    <form method="POST" action="{{ route('customers.import') }}" enctype="multipart/form-data" class="inline-pop-body" data-loading novalidate>@csrf
                        <p class="muted small">One row per customer. Code updates that customer; blank code creates one (or updates the customer with the same KRA PIN or email). Blank cells leave values unchanged. Credit terms are not imported.
                            Set <strong>portal_login</strong> to <em>yes</em> to also create a customer-portal login. The whole file is rejected if any row is wrong.
                            <a href="{{ route('customers.template') }}">Blank template</a> · <a href="{{ route('customers.export') }}">Current customers</a></p>
                        @error('file')<div class="notice notice-danger mb-2"><x-icon name="alert"/><div class="small">@foreach ($errors->get('file') as $m)<div>{{ $m }}</div>@endforeach</div></div>@enderror
                        <div class="form-group" style="width:100%"><label class="label" for="c_file">Excel or CSV <span class="req">*</span></label>
                            <input id="c_file" type="file" name="file" class="input @error('file') is-invalid @enderror" accept=".xlsx,.xls,.csv" required></div>
                        <label class="check small"><input type="checkbox" name="check_only" value="1" checked> Check only (don't save yet)</label>
                        @can('users.create')<label class="check small"><input type="checkbox" name="send_invites" value="1" checked> Email set-password links to new portal logins</label>@endcan
                        <button type="submit" class="btn btn-primary btn-sm mt-1" data-loading-text="Uploading…">Upload</button>
                    </form></details>
                <a href="{{ route('customers.create') }}" class="btn btn-primary btn-sm"><x-icon name="plus"/> New customer</a>
            @endcan
        </div>
    </div>

    <div class="card">
        <form id="customer-filters" class="filters-inline" data-auto-submit>
            <div class="form-group">
                <label class="label" for="flt_type">Type</label>
                <select id="flt_type" name="type"><option value="">All types</option>@foreach (config('sales.customer_types') as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select>
            </div>
            <div class="form-group">
                <label class="label" for="flt_status">Status</label>
                <select id="flt_status" name="status"><option value="">All</option>@foreach (\App\Models\Customer::STATUSES as $v => [$l])<option value="{{ $v }}">{{ $l }}</option>@endforeach</select>
            </div>
            <div class="form-group">
                <label class="label" for="flt_terms">Terms</label>
                <select id="flt_terms" name="payment_mode"><option value="">Cash & credit</option><option value="cash">Cash</option><option value="credit">Credit</option></select>
            </div>
            <div class="form-group">
                <label class="label" for="flt_branch">Branch</label>
                <select id="flt_branch" name="branch_id"><option value="">All branches</option>@foreach ($branches as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
            </div>
            <div class="form-group">
                <span class="label">&nbsp;</span>
                <label class="check small"><input type="checkbox" name="mine" value="1"> My accounts</label>
            </div>
        </form>
        <div class="dt-wrap">
            <table class="table table-striped table-sm fs-sm" data-datatable data-ajax="{{ route('customers.data') }}" data-filter-form="#customer-filters">
                <thead>
                    <tr>
                        <th data-data="name">Customer</th>
                        <th data-data="contact">Contact</th>
                        <th data-data="type">Type</th>
                        <th data-data="terms">Terms</th>
                        <th data-data="manager" data-orderable="false">Account manager</th>
                        <th data-data="open" data-class="text-end">Open orders</th>
                        <th data-data="status">Status</th>
                        <th data-data="actions" data-orderable="false" data-searchable="false" data-class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
@endsection
