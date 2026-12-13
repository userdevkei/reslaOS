@extends('layouts.app')
@section('title', $resource->plural())

@section('content')
    <div class="page-header">
        <div>
            <h1>{{ $resource->plural() }}</h1>
            <p>{{ $resource->description() }}</p>
        </div>
        @can($resource->permission('manage'))
            <a href="{{ route('setup.create', $resource->key()) }}" class="btn btn-primary"><x-icon name="plus"/> Add {{ strtolower($resource->singular()) }}</a>
        @endcan
    </div>

    @include('setup.partials.tabs')

    <div class="card">
        @php $filters = $resource->filters(); @endphp
        @if ($resource->hasActiveFlag() || $filters)
            <form id="setup-filters" class="filters-inline" data-auto-submit>
                @if ($resource->hasActiveFlag())
                    <div class="form-group">
                        <label class="label" for="flt_status">Status</label>
                        <select id="flt_status" name="status">
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                            <option value="all">All</option>
                        </select>
                    </div>
                @endif
                @foreach ($filters as $name => $filter)
                    <div class="form-group">
                        <label class="label" for="flt_{{ $name }}">{{ $filter['label'] }}</label>
                        <select id="flt_{{ $name }}" name="{{ $name }}">
                            <option value="">All</option>
                            @foreach (($filter['options'])() as $value => $label)
                                <option value="{{ $value }}" @selected((string) request($name) === (string) $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
            </form>
        @endif

        <div class="dt-wrap">
            <table class="table table-striped table-sm fs-sm" data-datatable
                   data-ajax="{{ route('setup.data', $resource->key()) }}" @if ($resource->hasActiveFlag() || $filters) data-filter-form="#setup-filters" @endif>
                <thead>
                    <tr>
                        @foreach ($resource->columns() as $key => $column)
                            <th data-data="{{ $key }}"
                                @if (empty($column['order'])) data-orderable="false" @endif
                                @if (! empty($column['class'])) data-class="{{ $column['class'] }}" @endif>{{ $column['label'] }}</th>
                        @endforeach
                        <th data-data="actions" data-orderable="false" data-searchable="false" data-class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
@endsection
