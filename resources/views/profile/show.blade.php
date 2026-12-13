@extends('layouts.app')
@section('title', 'My profile')

@section('content')
    <div class="page-header">
        <div class="profile-head">
            <span class="avatar avatar-lg">{{ $user->initials }}</span>
            <div>
                <h1>{{ $user->name }}</h1>
                <p>{{ $user->email }}@if ($user->phone) · {{ $user->phone }}@endif</p>
            </div>
        </div>
    </div>

    <nav class="tabs" aria-label="Profile sections">
        @foreach ($tabs as $key => [$label, $icon])
            <a href="{{ route('profile.show', $key === 'details' ? [] : $key) }}" class="tab {{ $tab === $key ? 'active' : '' }}" @if ($tab === $key) aria-current="page" @endif>
                <x-icon :name="$icon"/> {{ $label }}
            </a>
        @endforeach
    </nav>

    <div class="product-layout">
        <div class="stack">
            @include('profile.tabs.' . $tab)
        </div>

        <aside class="stack">
            <div class="card">
                <div class="card-header"><h2 class="card-title">Account</h2></div>
                <div class="card-body">
                    <dl class="kv">
                        <dt>Status</dt><dd>@if ($user->is_active)<span class="badge badge-success">Active</span>@else<span class="badge">Inactive</span>@endif</dd>
                        <dt>Roles</dt>
                        <dd>
                            @if ($user->is_platform_admin)<span class="badge badge-info">Super admin</span>@endif
                            @forelse ($user->roles as $role)
                                <div>{{ $role->name }}</div>
                            @empty
                                @unless ($user->is_platform_admin)<span class="muted">None</span>@endunless
                            @endforelse
                        </dd>
                        <dt>Last sign-in</dt><dd>{{ $user->last_login_at ? local_datetime($user->last_login_at) : '—' }}@if ($user->last_login_ip)<div class="muted small">{{ $user->last_login_ip }}</div>@endif</dd>
                        <dt>Member since</dt><dd>{{ local_datetime($user->created_at) }}</dd>
                        <dt>User ID</dt><dd class="mono">{{ $user->id }}</dd>
                    </dl>
                </div>
                <div class="card-footer-bar muted small">Roles and status are managed by an administrator.</div>
            </div>
        </aside>
    </div>
@endsection
