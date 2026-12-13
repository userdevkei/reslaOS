@extends('layouts.app')
@section('title', 'Audit logs')

@section('content')
    <div class="page-header">
        <div>
            <h1>Audit logs</h1>
            <p>Who did what, when, from where, and what changed. Entries are append-only and hash-chained.</p>
        </div>
        @can('audit.export')
            <a href="{{ route('audit.export') }}" class="btn btn-secondary" data-export-link data-export-table="#audit-table"><x-icon name="download"/> Export CSV</a>
        @endcan
    </div>

    <div class="card">
        <form id="audit-filters" class="filters-inline" data-auto-submit>
            <div class="form-group">
                <label class="label" for="event">Event</label>
                <select id="event" name="event">
                    <option value="">All events</option>
                    @foreach ($events as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label class="label" for="user">User</label>
                <select id="user" name="user" data-search>
                    <option value="">All users</option>
                    @foreach ($users as $u)
                        <option value="{{ $u->id }}">{{ $u->name }} — {{ $u->email }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label class="label" for="subject">Record type</label>
                <select id="subject" name="subject">
                    <option value="">All record types</option>
                    @foreach ($subjects as $type)
                        <option value="{{ $type }}">{{ \Illuminate\Support\Str::headline(class_exists($type) ? class_basename($type) : $type) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label class="label" for="from">From</label>
                <input id="from" name="from" type="date" class="input">
            </div>
            <div class="form-group">
                <label class="label" for="to">To</label>
                <input id="to" name="to" type="date" class="input">
            </div>
        </form>

        <div class="dt-wrap">
            <table id="audit-table" class="table table-striped table-sm fs-sm" data-datatable
                   data-ajax="{{ route('audit.data') }}" data-filter-form="#audit-filters" data-order='[[0,"desc"]]'>
                <thead>
                    <tr>
                        <th data-data="when">When</th>
                        <th data-data="user">User</th>
                        <th data-data="event">Event</th>
                        <th data-data="description" data-class="cell-wrap">Description</th>
                        <th data-data="record">Record</th>
                        <th data-data="ip">IP address</th>
                        <th data-data="actions" data-orderable="false" data-searchable="false" data-class="text-end"></th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
@endsection
