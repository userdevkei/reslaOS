@extends('layouts.app')
@section('title', 'Suppliers')

@section('content')
    <div class="page-header">
        <div>
            <h1>Suppliers</h1>
            <p>Who Polparts buys from. New suppliers are onboarded with their KRA and compliance documents and approved before they can be put on an LPO.</p>
        </div>
        <div class="header-actions">
            @if ($counts['pending'] ?? 0)<span class="badge badge-warning">{{ $counts['pending'] }} awaiting approval</span>@endif
            @if ($expiring)<span class="badge badge-warning" title="Expired or expiring within {{ config('suppliers.expiry_warning_days') }} days">{{ $expiring }} document(s) expiring</span>@endif
            @can('suppliers.manage')
                <a href="{{ route('suppliers.create') }}" class="btn btn-primary btn-sm"><x-icon name="plus"/> New supplier</a>
            @endcan
        </div>
    </div>

    <div class="card">
        <form id="supplier-filters" class="filters-inline" data-auto-submit>
            <div class="form-group">
                <label class="label" for="flt_status">Status</label>
                <select id="flt_status" name="status">
                    <option value="">All</option>
                    @foreach (\App\Models\Supplier::STATUSES as $value => [$label])
                        <option value="{{ $value }}">{{ $label }}{{ isset($counts[$value]) ? ' (' . $counts[$value] . ')' : '' }}</option>
                    @endforeach
                    <option value="inactive">Inactive</option>
                </select>
            </div>
            <div class="form-group">
                <label class="label" for="flt_type">Type</label>
                <select id="flt_type" name="type">
                    <option value="">All types</option>
                    @foreach (\App\Models\Supplier::TYPES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                </select>
            </div>
            <div class="form-group">
                <label class="label" for="flt_category">Category</label>
                <select id="flt_category" name="category">
                    <option value="">All categories</option>
                    @foreach (\App\Models\Supplier::CATEGORIES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                </select>
            </div>
        </form>
        <div class="dt-wrap">
            <table class="table table-striped table-sm fs-sm" data-datatable data-ajax="{{ route('suppliers.data') }}" data-filter-form="#supplier-filters">
                <thead>
                    <tr>
                        <th data-data="name">Supplier</th>
                        <th data-data="type">Type</th>
                        <th data-data="contact">Contact</th>
                        <th data-data="terms">Terms</th>
                        <th data-data="rating" data-class="text-end">Rating</th>
                        <th data-data="open" data-class="text-end">Open LPOs</th>
                        <th data-data="status">Status</th>
                        <th data-data="actions" data-orderable="false" data-searchable="false" data-class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
@endsection
