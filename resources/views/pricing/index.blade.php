@extends('layouts.app')
@section('title', 'Pricing')

@section('content')
    <div class="page-header">
        <div>
            <h1>Pricing</h1>
            <p>Price lists by tier and branch, with quantity breaks and effective dates. Quotations take the customer's own price first, then their list, then the branch default list, then the company default list.</p>
        </div>
        <div class="header-actions"><a href="{{ route('pricing.floors') }}" class="btn btn-secondary btn-sm"><x-icon name="tag"/> Price floors</a></div>
    </div>

    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif
    @if (! $lists->contains(fn ($l) => $l->is_default && ! $l->branch_id && $l->is_active))
        <div class="notice notice-warning"><x-icon name="alert"/><span>No active company default list yet — quotations will need prices typed in. Create one and tick "Default".</span></div>
    @endif

    <div class="card">
        <div class="dt-wrap">
            <table class="table table-striped table-sm fs-sm" data-datatable>
                <thead><tr><th>Code</th><th>Name</th><th>Type</th><th>Branch</th><th>Prices</th><th data-class="text-end">Items</th><th>Status</th><th data-orderable="false" data-searchable="false" data-class="text-end">Actions</th></tr></thead>
                <tbody>
                @foreach ($lists as $l)
                    <tr>
                        <td class="mono strong"><a href="{{ route('pricing.show', $l) }}">{{ $l->code }}</a></td>
                        <td>{{ $l->name }} @if ($l->is_default)<span class="badge badge-info">Default{{ $l->branch_id ? ' for branch' : '' }}</span>@endif</td>
                        <td>{{ $types[$l->type] ?? $l->type }}</td>
                        <td>{{ $l->branch?->name ?? 'All branches' }}</td>
                        <td>{{ $l->prices_include_vat ? 'Incl. VAT' : 'Excl. VAT' }}</td>
                        <td>{{ number_format($l->items_count) }}</td>
                        <td>{!! $l->is_active ? '<span class="badge badge-success">Active</span>' : '<span class="badge">Inactive</span>' !!}</td>
                        <td><div class="actions"><a href="{{ route('pricing.show', $l) }}" class="btn btn-secondary btn-sm">Open</a></div></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>

    @can('pricing.manage')
        <form method="POST" action="{{ route('pricing.store') }}" class="card" data-loading novalidate>
            @csrf
            <div class="card-header"><h2 class="card-title">New price list</h2></div>
            <div class="card-body">
                <div class="form-grid">
                    @include('partials.forms.field', ['name' => 'code', 'label' => 'Code', 'required' => true, 'maxlength' => 20, 'placeholder' => 'RETAIL'])
                    @include('partials.forms.field', ['name' => 'name', 'label' => 'Name', 'required' => true, 'maxlength' => 120, 'placeholder' => 'Retail prices 2026'])
                    @include('partials.forms.select', ['name' => 'type', 'label' => 'Type', 'options' => $types, 'value' => 'retail', 'required' => true])
                    @include('partials.forms.select', ['name' => 'branch_id', 'label' => 'Branch', 'options' => $branches, 'empty' => 'All branches'])
                    @include('partials.forms.select', ['name' => 'copy_from', 'label' => 'Start from list', 'options' => $lists->pluck('name', 'id'), 'empty' => 'Empty list'])
                    @include('partials.forms.field', ['name' => 'adjust_percent', 'label' => 'Adjust copied prices by %', 'type' => 'number', 'step' => '0.01', 'placeholder' => '-5 for trade'])
                    @include('partials.forms.switch', ['name' => 'prices_include_vat', 'label' => 'Prices include VAT'])
                    @include('partials.forms.switch', ['name' => 'is_default', 'label' => 'Default list (company, or for the branch chosen)'])
                    @include('partials.forms.field', ['name' => 'notes', 'label' => 'Notes', 'maxlength' => 255, 'full' => true])
                </div>
            </div>
            <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm"><x-icon name="plus"/> Create list</button></div>
        </form>
    @endcan
@endsection
