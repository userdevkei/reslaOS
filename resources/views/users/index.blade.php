@extends('layouts.app')
@section('title', 'Users')

@section('content')
    <div class="page-header">
        <div>
            <h1>Users</h1>
            <p>People who can sign in, their roles and account status.</p>
        </div>
        <div class="header-actions">
        <a href="{{ route('users.export') }}" class="btn btn-secondary btn-sm"><x-icon name="download"/> Excel</a>
        @can('users.create')@can('users.update')
            <details class="inline-pop inline-pop-wide"><summary class="btn btn-secondary btn-sm"><x-icon name="upload"/> Import</summary>
                <form method="POST" action="{{ route('users.import') }}" enctype="multipart/form-data" class="inline-pop-body" data-loading novalidate>@csrf
                    <p class="muted small">One row per person; the email is the key (existing email = update, new email = new user). Roles by name, branches by code, comma-separated. The whole file is rejected if any row is wrong.
                        <a href="{{ route('users.template') }}">Blank template</a> · <a href="{{ route('users.export') }}">Current users</a></p>
                    <div class="form-group" style="width:100%"><label class="label" for="u_file">Excel or CSV <span class="req">*</span></label>
                        <input id="u_file" type="file" name="file" class="input @error('file') is-invalid @enderror" accept=".xlsx,.xls,.csv" required></div>
                    <label class="check small"><input type="checkbox" name="check_only" value="1" checked> Check only (don't save yet)</label>
                    <label class="check small"><input type="checkbox" name="send_invites" value="1" checked> Email set-password links to new users without a password</label>
                    <button type="submit" class="btn btn-primary btn-sm mt-1" data-loading-text="Uploading…">Upload</button>
                </form></details>
        @endcan @endcan
        @can('users.create')
            <a href="{{ route('users.create') }}" class="btn btn-primary btn-sm"><x-icon name="plus"/> Add user</a>
        @endcan
        </div>
    </div>

    <div class="card">
        <form id="user-filters" class="filters-inline" data-auto-submit>
            <div class="form-group">
                <label class="label" for="status">Status</label>
                <select id="status" name="status">
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                    @canany(['users.restore', 'users.delete'])<option value="deleted">Deleted</option>@endcanany
                    <option value="all">All</option>
                </select>
            </div>
            <div class="form-group">
                <label class="label" for="role">Role</label>
                <select id="role" name="role">
                    <option value="">All roles</option>
                    @foreach ($roles as $role)
                        <option value="{{ $role->id }}">{{ $role->name }}</option>
                    @endforeach
                </select>
            </div>
        </form>

        <div class="dt-wrap">
            <table class="table table-striped table-sm fs-sm" data-datatable
                   data-ajax="{{ route('users.data') }}" data-filter-form="#user-filters" data-order='[[0,"asc"]]'>
                <thead>
                    <tr>
                        <th data-data="name">Name</th>
                        <th data-data="phone">Phone</th>
                        <th data-data="roles" data-orderable="false">Roles</th>
                        <th data-data="status">Status</th>
                        <th data-data="last_login">Last sign-in</th>
                        <th data-data="actions" data-orderable="false" data-searchable="false" data-class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
@endsection
