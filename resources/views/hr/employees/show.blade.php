@extends('layouts.app')
@section('title', $emp->name)

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('hr.employees.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to employees</a>
            <h1>{{ $emp->name }} {!! $emp->statusBadge() !!}</h1>
            <p><span class="mono">{{ $emp->number }}</span> · {{ $emp->job_title ?? 'No title' }}{{ $emp->grade ? ' (' . $emp->grade . ')' : '' }} · {{ $emp->department?->name ?? 'No department' }} · {{ $emp->branch?->name ?? 'No branch' }}</p>
        </div>
        <div class="header-actions">
            @can('hr.manage')
                @if ($emp->status !== 'exited')
                    <details class="inline-pop"><summary class="btn btn-primary btn-sm"><x-icon name="plus"/> HR event</summary>
                        <div class="inline-pop-body stack-sm">
                            @foreach (config('hr.events') as $k => $def)
                                @continue(in_array($k, ['confirmation', 'probation_extend'], true) && $emp->status !== 'probation')
                                @continue($k === 'reinstatement' && $emp->status !== 'suspended')
                                @continue($k === 'suspension' && $emp->status === 'suspended')
                                <a href="{{ route('hr.events.create', [$emp, 'type' => $k]) }}" class="btn btn-ghost btn-sm">{{ $def['label'] }}</a>
                            @endforeach
                        </div></details>
                @endif
                <a href="{{ route('hr.employees.edit', $emp) }}" class="btn btn-secondary btn-sm"><x-icon name="edit"/> Edit</a>
            @endcan
            @can('hr.leave.manage')<a href="{{ route('hr.leave.create', ['employee' => $emp->id]) }}" class="btn btn-secondary btn-sm"><x-icon name="calendar"/> Leave</a>@endcan
            @can('payroll.payslips')
                <details class="inline-pop"><summary class="btn btn-secondary btn-sm">P9</summary>
                    <form method="GET" action="{{ route('payroll.p9', $emp) }}" target="_blank" class="inline-pop-body">
                        <select name="year" class="input input-sm" aria-label="Year">@for ($y = now()->year; $y >= max(now()->year - 6, $emp->hire_date->year); $y--)<option>{{ $y }}</option>@endfor</select>
                        <button type="submit" class="btn btn-primary btn-sm">Open</button></form></details>
            @endcan
        </div>
    </div>
    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif
    @if ($emp->status === 'probation' && $emp->probation_end && $emp->probation_end->lte(today()->addDays(14)))
        <div class="notice notice-warning"><x-icon name="alert"/><span>Probation ends {{ $emp->probation_end->format('d M Y') }}. Raise a confirmation or an extension.</span></div>
    @endif

    <nav class="tabs" aria-label="Employee sections">
        @foreach ($tabs as $key => [$label, $icon])
            <a href="{{ route('hr.employees.show', [$emp, $key]) }}" class="tab {{ $tab === $key ? 'active' : '' }}" @if ($tab === $key) aria-current="page" @endif><x-icon :name="$icon"/> {{ $label }}</a>
        @endforeach
    </nav>

    <div class="product-layout">
        <div class="stack">@include('hr.employees.tabs.' . $tab)</div>
        <aside class="stack">
            <div class="card">
                <div class="card-header"><h2 class="card-title">Employment</h2></div>
                <div class="card-body"><dl class="kv">
                    <dt>Type</dt><dd>{{ config("hr.employment_types.{$emp->employment_type}") }}</dd>
                    <dt>Hired</dt><dd>{{ $emp->hire_date->format('d M Y') }} ({{ $emp->serviceLabel() }})</dd>
                    @if ($emp->probation_end)<dt>Probation</dt><dd>{{ $emp->confirmed_on ? 'Confirmed ' . $emp->confirmed_on->format('d M Y') : 'Ends ' . $emp->probation_end->format('d M Y') }}</dd>@endif
                    @if ($emp->contract_end)<dt>Contract ends</dt><dd class="{{ $emp->contract_end->lte(today()->addDays(30)) ? 'text-danger strong' : '' }}">{{ $emp->contract_end->format('d M Y') }}</dd>@endif
                    @if ($emp->exit_date)<dt>Exit</dt><dd>{{ $emp->exit_date->format('d M Y') }} — {{ config("hr.exit_reasons.{$emp->exit_reason}", $emp->exit_reason) }}</dd>@endif
                    <dt>Reports to</dt><dd>@if ($emp->supervisor)<a href="{{ route('hr.employees.show', $emp->supervisor) }}">{{ $emp->supervisor->name }}</a>@else — @endif</dd>
                    @if ($emp->reports->isNotEmpty())<dt>Direct reports</dt><dd>@foreach ($emp->reports as $r)<a href="{{ route('hr.employees.show', $r) }}">{{ $r->name }}</a>@if (! $loop->last), @endif @endforeach</dd>@endif
                </dl></div>
            </div>
            <div class="card">
                <div class="card-header"><h2 class="card-title">Login</h2></div>
                <div class="card-body stack-sm">
                    @if ($emp->user)
                        <div><span class="strong">{{ $emp->user->email }}</span> {!! $emp->user->is_active ? '<span class="badge badge-success">Active</span>' : '<span class="badge">Disabled</span>' !!}</div>
                        <div class="small muted">Self-service: My HR (profile, leave, payslips, P9). Disabled automatically on exit.</div>
                    @else
                        <div class="small muted">Not linked. Without a login the employee cannot use self-service and cannot approve leave for their team.</div>
                    @endif
                    @can('hr.link_users')
                        <form method="POST" action="{{ route('hr.employees.user', $emp) }}" class="inline-form" style="width:100%">@csrf
                            <select name="user_id" class="input input-sm" aria-label="User"><option value="">— none —</option>
                                @if ($emp->user)<option value="{{ $emp->user_id }}" selected>{{ $emp->user->name }} — {{ $emp->user->email }}</option>@endif
                                @foreach ($users ?? [] as $id => $l)<option value="{{ $id }}">{{ $l }}</option>@endforeach
                            </select>
                            <button type="submit" class="btn btn-secondary btn-sm">{{ $emp->user ? 'Change' : 'Link' }}</button></form>
                        @if ($tab !== 'overview')<div class="small muted">Open Overview to choose from all unlinked logins.</div>@endif
                    @endcan
                    @if (! $emp->user)
                        @can('users.create')@can('hr.link_users')
                        <details class="inline-pop inline-pop-wide"><summary class="btn btn-primary btn-sm">Create login</summary>
                            <form method="POST" action="{{ route('hr.employees.login', $emp) }}" class="inline-pop-body" novalidate>@csrf
                                <div class="form-grid">
                                    <div class="form-group span-2"><label class="label">Login email</label><input type="email" name="login_email" class="input" maxlength="150" value="{{ old('login_email', $emp->work_email) }}" required></div>
                                    <div class="form-group span-2"><label class="label">Roles</label><select name="login_roles[]" multiple>@foreach (\App\Models\Role::whereIn('id', app(\App\Services\Access\AccessService::class)->assignableRoleIds(auth()->user()))->orderBy('name')->pluck('name', 'id') as $rid => $rn)<option value="{{ $rid }}">{{ $rn }}</option>@endforeach</select></div>
                                    <div class="form-group span-2"><label class="label">Password (optional)</label><input type="password" name="login_password" class="input" autocomplete="new-password"><span class="hint">Leave blank to email a set-password link.</span></div>
                                </div>
                                <button class="btn btn-primary btn-sm mt-1">Create and link</button></form></details>
                        @endcan @endcan
                    @endif
                </div>
            </div>
            <div class="card">
                <div class="card-header"><h2 class="card-title">Next of kin & emergency</h2></div>
                <div class="card-body stack-sm">
                    @forelse ($emp->contacts as $c)
                        <div class="small"><span class="strong">{{ $c->name }}</span> · {{ config("hr.relationships.{$c->relationship}") }}
                            @if ($c->is_emergency)<span class="badge badge-info">Emergency</span>@endif @if ($c->is_beneficiary)<span class="badge">Beneficiary {{ $c->benefit_share ? (float) $c->benefit_share . '%' : '' }}</span>@endif
                            <div class="muted">{{ collect([$c->phone, $c->email])->filter()->implode(' · ') }}</div>
                            @can('hr.manage')<form method="POST" action="{{ route('hr.contacts.destroy', [$emp, $c]) }}" data-confirm="Remove {{ $c->name }}?" class="d-inline">@csrf @method('DELETE')<button class="btn btn-ghost btn-sm" type="submit">Remove</button></form>@endcan
                        </div>
                    @empty
                        <div class="small muted">None recorded.</div>
                    @endforelse
                    @can('hr.manage')
                        <details class="inline-pop"><summary class="btn btn-secondary btn-sm"><x-icon name="plus"/> Add contact</summary>
                            <form method="POST" action="{{ route('hr.contacts.store', $emp) }}" class="inline-pop-body stack-sm" novalidate>@csrf
                                <input type="text" name="name" class="input" placeholder="Name" maxlength="150" required aria-label="Name">
                                <select name="relationship" class="input input-sm" aria-label="Relationship">@foreach (config('hr.relationships') as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                                <input type="tel" name="phone" class="input" placeholder="Phone" aria-label="Phone"><input type="email" name="email" class="input" placeholder="Email" aria-label="Email">
                                <label class="check small"><input type="checkbox" name="is_emergency" value="1" checked> Emergency contact</label>
                                <label class="check small"><input type="checkbox" name="is_beneficiary" value="1"> Beneficiary</label>
                                <input type="number" name="benefit_share" class="input" placeholder="Share %" min="0" max="100" step="any" aria-label="Share">
                                <button type="submit" class="btn btn-primary btn-sm">Add</button></form></details>
                    @endcan
                </div>
            </div>
        </aside>
    </div>
@endsection
