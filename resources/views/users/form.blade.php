@extends('layouts.app')
@section('title', $user->exists ? 'Edit user' : 'Add user')

@section('content')
    @php
        $me     = auth()->user();
        $isSelf = $user->exists && $me->is($user);
    @endphp

    <div class="page-header">
        <div>
            <a href="{{ route('users.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to users</a>
            <h1>{{ $user->exists ? $user->name : 'Add user' }}</h1>
            <p>{{ $user->exists ? $user->email : 'Create an account and choose what this person can access.' }}</p>
        </div>
    </div>

    <div class="settings-grid">
        <form method="POST" action="{{ $user->exists ? route('users.update', $user) : route('users.store') }}" class="stack" data-loading novalidate>
            @csrf
            @if ($user->exists) @method('PUT') @endif

            <div class="card">
                <div class="card-header"><h2 class="card-title">Personal details</h2></div>
                <div class="card-body">
                    <div class="form-grid">
                        @include('partials.forms.field', ['name' => 'first_name', 'label' => 'First name', 'value' => $user->first_name, 'required' => true, 'maxlength' => 60])
                        @include('partials.forms.field', ['name' => 'middle_name', 'label' => 'Middle name', 'value' => $user->middle_name, 'maxlength' => 60])
                        @include('partials.forms.field', ['name' => 'last_name', 'label' => 'Last name', 'value' => $user->last_name, 'required' => true, 'maxlength' => 60])
                        @include('partials.forms.field', ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'value' => $user->email, 'required' => true, 'maxlength' => 150, 'autocomplete' => 'off'])
                        @include('partials.forms.field', ['name' => 'phone', 'label' => 'Phone', 'type' => 'tel', 'value' => $user->phone, 'maxlength' => 20, 'placeholder' => '+254 7XX XXX XXX'])
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header"><h2 class="card-title">Access</h2></div>
                <div class="card-body">
                    @php $rolesLocked = $isSelf && ! $me->is_platform_admin; @endphp
                    <div class="form-group">
                        <label class="label" for="f_roles">Roles</label>
                        <select id="f_roles" name="roles[]" multiple data-placeholder="Choose roles" @disabled($rolesLocked)>
                            @foreach ($roles as $role)
                                <option value="{{ $role->id }}"
                                        @selected(in_array($role->id, $selectedRoles, true))
                                        @disabled(! in_array($role->id, $assignable, true))>{{ $role->name }}{{ $role->is_system ? ' (system)' : '' }}</option>
                            @endforeach
                        </select>
                        <span class="hint">
                            @if ($rolesLocked)
                                You can't change your own roles. Ask another administrator.
                            @else
                                Greyed-out roles include permissions you don't hold, so you can't assign or remove them.
                            @endif
                        </span>
                        @error('roles')<span class="error">{{ $message }}</span>@enderror
                        @error('roles.*')<span class="error">{{ $message }}</span>@enderror
                    </div>

                    <div class="form-group">
                        <label class="label" for="f_branches">Branches</label>
                        <select id="f_branches" name="branches[]" multiple data-placeholder="Choose branches" @disabled($rolesLocked)>
                            @foreach ($branchOptions as $bid => $bn)<option value="{{ $bid }}" @selected(in_array($bid, $selectedBranches, true))>{{ $bn }}</option>@endforeach
                        </select>
                        <span class="hint">Records of these branches only, unless a role grants “See records of every branch”. No branch = only company-wide records.</span>
                        @error('branches.*')<span class="error">{{ $message }}</span>@enderror
                    </div>

                    <div class="form-grid">
                        @include('partials.forms.switch', [
                            'name' => 'is_active', 'label' => 'Active', 'checked' => $user->is_active,
                            'hint' => $isSelf ? 'You cannot deactivate your own account.' : 'Inactive users cannot sign in.',
                            'disabled' => $isSelf,
                        ])
                        @if ($me->is_platform_admin)
                            @include('partials.forms.switch', [
                                'name' => 'is_platform_admin', 'label' => 'Super admin', 'checked' => $user->is_platform_admin,
                                'hint' => $isSelf ? 'You cannot remove your own super admin access.' : 'Bypasses all permission checks. Use sparingly.',
                                'disabled' => $isSelf,
                            ])
                        @endif
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header"><h2 class="card-title">Password</h2></div>
                <div class="card-body">
                    @if (! $user->exists)
                        <label class="check mb-3">
                            <input type="checkbox" name="send_invite" value="1" @checked(old('send_invite')) data-hide-when-checked="#password-fields">
                            Email the user a link to set their own password
                        </label>
                    @else
                        <p class="hint mb-3">Leave blank to keep the current password. Setting a new one signs the user out everywhere.</p>
                    @endif
                    <div id="password-fields" class="form-grid">
                        @include('partials.forms.password', ['name' => 'password', 'label' => $user->exists ? 'New password' : 'Password', 'required' => ! $user->exists,
                                 'hint' => 'At least 10 characters with upper and lower case letters, a number and a symbol.'])
                        @include('partials.forms.password', ['name' => 'password_confirmation', 'label' => 'Confirm password', 'required' => ! $user->exists])
                    </div>
                </div>
            </div>

            <div class="form-actions">
                <a href="{{ route('users.index') }}" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary" data-loading-text="Saving…"><x-icon name="check"/> {{ $user->exists ? 'Save changes' : 'Create user' }}</button>
            </div>
        </form>

        @if ($user->exists)
            <div class="stack">
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Account</h2></div>
                    <div class="card-body">
                        <dl class="kv">
                            <dt>Status</dt>
                            <dd>@if ($user->is_active)<span class="badge badge-success">Active</span>@else<span class="badge">Inactive</span>@endif</dd>
                            <dt>Created</dt><dd>{{ local_datetime($user->created_at) }}</dd>
                            <dt>Last sign-in</dt><dd>{{ local_datetime($user->last_login_at) }}</dd>
                            <dt>Last IP</dt><dd class="mono">{{ $user->last_login_ip ?? '—' }}</dd>
                            <dt>User ID</dt><dd class="mono">{{ $user->id }}</dd>
                        </dl>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header"><h2 class="card-title">Actions</h2></div>
                    <div class="card-body stack">
                        <form method="POST" action="{{ route('users.reset-link', $user) }}"
                              data-confirm="Email a password reset link to {{ $user->email }}?" data-confirm-button="Send link" data-confirm-tone="primary">
                            @csrf
                            <button type="submit" class="btn btn-secondary btn-block"><x-icon name="mail"/> Send password reset link</button>
                        </form>
                        @if (! $isSelf)
                            @can('users.delete')
                                <form method="POST" action="{{ route('users.destroy', $user) }}"
                                      data-confirm="Delete {{ $user->name }}? They will be signed out and unable to sign in. You can restore them later." data-confirm-button="Delete user">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-ghost-danger btn-block"><x-icon name="trash"/> Delete user</button>
                                </form>
                            @endcan
                        @endif
                    </div>
                </div>

                @can('audit.view')
                    <div class="card">
                        <div class="card-header">
                            <h2 class="card-title">Recent changes</h2>
                        </div>
                        @if ($history->isEmpty())
                            <div class="empty">No changes recorded yet.</div>
                        @else
                            <ul class="activity-list">
                                @foreach ($history as $log)
                                    <li>
                                        <span class="badge badge-{{ $log->event_tone }}">{{ $log->event_label }}</span>
                                        <a href="{{ route('audit.show', $log) }}" class="activity-text">{{ $log->description }}</a>
                                        <span class="muted small">{{ $log->causer_name ?? 'System' }} · {{ local_datetime($log->created_at) }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @endcan
            </div>
        @endif
    </div>
@endsection
