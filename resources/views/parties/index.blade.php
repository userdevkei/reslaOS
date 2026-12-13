@extends('layouts.app')
@section('title', 'Parties')

@section('content')
    <div class="page-header">
        <div>
            <h1>Parties</h1>
            <p>One shared record per organisation or person — suppliers today, customers and fleet owners as those modules arrive. Duplicates are flagged and can be merged.</p>
        </div>
        <div class="header-actions">
            @can('parties.manage')<a href="{{ route('parties.create') }}" class="btn btn-primary btn-sm"><x-icon name="plus"/> New party</a>@endcan
        </div>
    </div>

    <div class="card">
        <form id="party-filters" class="filters-inline" data-auto-submit>
            <div class="form-group">
                <label class="label" for="flt_role">Role</label>
                <select id="flt_role" name="role">
                    <option value="">All roles</option>
                    @foreach ($roles as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                </select>
            </div>
            <div class="form-group">
                <label class="label" for="flt_status">Status</label>
                <select id="flt_status" name="status">
                    <option value="live">Active & inactive</option>
                    @foreach (\App\Models\Party::STATUSES as $value => [$label])<option value="{{ $value }}">{{ $label }}</option>@endforeach
                    <option value="">All</option>
                </select>
            </div>
        </form>
        <div class="dt-wrap">
            <table class="table table-striped table-sm fs-sm" data-datatable data-ajax="{{ route('parties.data') }}" data-filter-form="#party-filters">
                <thead>
                    <tr>
                        <th data-data="name">Name</th>
                        <th data-data="contact">Contact</th>
                        <th data-data="roles" data-orderable="false">Roles</th>
                        <th data-data="city">Town</th>
                        <th data-data="status">Status</th>
                        <th data-data="actions" data-orderable="false" data-searchable="false" data-class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
@endsection
