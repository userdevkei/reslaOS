@extends('layouts.app')
@section('title', 'Products')

@section('content')
    <div class="page-header">
        <div>
            <h1>Products</h1>
            <p>The single catalogue: part numbers, specifications, fitment, images and supersession.</p>
        </div>
        <div class="header-actions">
            @can('products.view')
                <a href="{{ route('products.lookup') }}" class="btn btn-secondary"><x-icon name="search"/> Product lookup</a>
            @endcan
            @can('products.export')
                <a href="{{ route('products.export') }}" class="btn btn-secondary" data-export-link data-export-table="#products-table"><x-icon name="download"/> Export</a>
            @endcan
            @can('products.import')
                <a href="{{ route('products.import') }}" class="btn btn-secondary"><x-icon name="upload"/> Import</a>
            @endcan
            @can('products.create')
                <a href="{{ route('products.create') }}" class="btn btn-primary"><x-icon name="plus"/> Add product</a>
            @endcan
        </div>
    </div>

    <div class="card">
        <form id="product-filters" class="filters-inline" data-auto-submit>
            <div class="form-group">
                <label class="label" for="flt_status">Status</label>
                <select id="flt_status" name="status">
                    <option value="current">Current (draft, active, inactive)</option>
                    <option value="">All</option>
                    @foreach (\App\Models\Product::STATUSES as $value => [$label])
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label class="label" for="flt_category">Category</label>
                <select id="flt_category" name="category" data-search>
                    <option value="">All categories</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}">{{ $category->path }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label class="label" for="flt_brand">Brand</label>
                <select id="flt_brand" name="brand">
                    <option value="">All brands</option>
                    @foreach ($brands as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label class="label" for="flt_genuineness">Genuine / equivalent</label>
                <select id="flt_genuineness" name="genuineness">
                    <option value="">All</option>
                    @foreach (\App\Models\Product::GENUINENESS as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label class="label" for="flt_type">Type</label>
                <select id="flt_type" name="type">
                    <option value="">All types</option>
                    @foreach (\App\Models\Product::TYPES as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </form>

        <div class="dt-wrap">
            <table id="products-table" class="table table-striped table-sm fs-sm" data-datatable
                   data-ajax="{{ route('products.data') }}" data-filter-form="#product-filters" data-order='[[1,"asc"]]'>
                <thead>
                    <tr>
                        <th data-data="image" data-orderable="false" data-searchable="false" data-class="cell-thumb"></th>
                        <th data-data="product">SKU / name</th>
                        <th data-data="oem_number">OEM no.</th>
                        <th data-data="category">Category</th>
                        <th data-data="brand">Brand</th>
                        <th data-data="genuineness">Genuine / equiv.</th>
                        <th data-data="unit" data-orderable="false">Unit</th>
                        <th data-data="status">Status</th>
                        <th data-data="actions" data-orderable="false" data-searchable="false" data-class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
@endsection
