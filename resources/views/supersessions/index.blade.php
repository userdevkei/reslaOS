@extends('layouts.app')
@section('title', 'Superseding chain')

@section('content')
    <div class="page-header">
        <div>
            <h1>Superseding chain</h1>
            <p>Effective-dated part replacements. Only verified links in effect steer sales — a second person verifies each link.</p>
        </div>
        @if ($pendingCount)
            <span class="badge badge-warning">{{ $pendingCount }} awaiting verification</span>
        @endif
    </div>

    @if ($errors->any())
        <div class="alert alert-error" role="alert"><x-icon name="alert"/><span>{{ implode(' ', array_unique($errors->all())) }}</span></div>
    @endif

    <div class="card">
        <form id="link-filters" class="filters-inline" data-auto-submit>
            <div class="form-group">
                <label class="label" for="flt_status">Status</label>
                <select id="flt_status" name="status">
                    <option value="">All</option>
                    <option value="in_effect">In effect now</option>
                    @foreach (\App\Models\ProductSupersession::STATUSES as $value => [$label])
                        <option value="{{ $value }}" @selected($value === 'pending' && $pendingCount)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label class="label" for="flt_type">Type</label>
                <select id="flt_type" name="type">
                    <option value="">All types</option>
                    @foreach ($types as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </form>

        <div class="dt-wrap">
            <table class="table table-striped table-sm fs-sm" data-datatable data-ajax="{{ route('supersessions.data') }}" data-filter-form="#link-filters">
                <thead>
                    <tr>
                        <th data-data="old" data-orderable="false">Old part</th>
                        <th data-data="new" data-orderable="false">Replacement</th>
                        <th data-data="type">Type</th>
                        <th data-data="effective">Effective</th>
                        <th data-data="status">Status</th>
                        <th data-data="people" data-orderable="false">Maker / checker</th>
                        <th data-data="actions" data-orderable="false" data-searchable="false" data-class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
    <p class="muted small">To propose a link, open the old or new product and use its Supersession tab.</p>
@endsection
