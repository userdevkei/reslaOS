@extends('layouts.app')
@section('title', 'Roles & permissions')

@section('content')
    <div class="page-header">
        <div>
            <h1>Roles &amp; permissions</h1>
            <p>A role is a named set of permissions. Assign roles to users on the user's page.</p>
        </div>
        @can('roles.create')
            <a href="{{ route('roles.create') }}" class="btn btn-primary"><x-icon name="plus"/> New role</a>
        @endcan
    </div>

    <div class="card">
        <div class="dt-wrap">
            <table class="table table-striped table-sm fs-sm" data-datatable>
                <thead>
                    <tr>
                        <th>Role</th>
                        <th>Type</th>
                        <th>Permissions</th>
                        <th>Users</th>
                        <th>Updated</th>
                        <th data-orderable="false" data-searchable="false" data-class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($roles as $role)
                        <tr>
                            <td class="cell-wrap">
                                <div class="strong">{{ $role->name }}</div>
                                @if ($role->description)<div class="muted small">{{ $role->description }}</div>@endif
                            </td>
                            <td>@if ($role->is_system)<span class="badge badge-info">System</span>@else<span class="badge">Custom</span>@endif</td>
                            <td data-order="{{ $role->permissions_count }}">{{ $role->permissions_count }}</td>
                            <td data-order="{{ $role->users_count }}">{{ $role->users_count }}</td>
                            <td data-order="{{ $role->updated_at?->timestamp }}">{{ local_datetime($role->updated_at) }}</td>
                            <td>
                                <div class="actions">
                                    <a href="{{ route('roles.edit', $role) }}" class="btn btn-secondary btn-sm">
                                        @if (! $role->is_system && auth()->user()->can('roles.update'))<x-icon name="edit"/> Edit @else<x-icon name="eye"/> View @endif
                                    </a>
                                    @can('roles.create')
                                        <a href="{{ route('roles.create', ['from' => $role->id]) }}" class="btn btn-ghost btn-sm" title="Clone"><x-icon name="copy"/></a>
                                    @endcan
                                    @if (! $role->is_system)
                                        @can('roles.delete')
                                            <form method="POST" action="{{ route('roles.destroy', $role) }}"
                                                  data-confirm="Delete role {{ $role->name }}? This cannot be undone." data-confirm-button="Delete role">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-ghost-danger btn-sm" aria-label="Delete {{ $role->name }}"><x-icon name="trash"/></button>
                                            </form>
                                        @endcan
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection
