@extends('layouts.app')
@section('title', 'Employees from users')
@section('content')
    <div class="page-header"><div><a href="{{ route('hr.employees.index') }}" class="back-link"><x-icon name="arrow-left"/> Employees</a>
        <h1>Create employees from users</h1>
        <p>Active logins with no employee record. Each ticked user becomes an employee linked to that login: name, phone and work email come from the user; branch is the user's branch when they have exactly one.</p></div></div>

    @if ($users->isEmpty())
        <div class="card"><div class="card-body muted">Every active user already has an employee record.</div></div>
    @else
    <form method="POST" action="{{ route('hr.employees.from-users.store') }}" novalidate>@csrf
        <div class="card mb-1"><div class="card-header"><h2 class="card-title">Defaults for the new records</h2></div>
            <div class="card-body form-grid">
                @include('partials.forms.field', ['name' => 'hire_date', 'label' => 'Hire date', 'type' => 'date', 'value' => today()->toDateString(), 'required' => true])
                @include('partials.forms.select', ['name' => 'employment_type', 'label' => 'Employment type', 'options' => config('hr.employment_types'), 'value' => 'permanent', 'required' => true])
                @include('partials.forms.select', ['name' => 'branch_id', 'label' => 'Branch (users with none or several)', 'options' => $branches, 'empty' => '—'])
                @include('partials.forms.select', ['name' => 'department_id', 'label' => 'Department', 'options' => $departments, 'empty' => '—'])
                @include('partials.forms.field', ['name' => 'job_title', 'label' => 'Job title', 'maxlength' => 120])
                <div class="form-group"><span class="label">&nbsp;</span>
                    <label class="check small"><input type="checkbox" name="job_title_from_role" value="1"> Use each user's first role as job title</label>
                    <label class="check small"><input type="checkbox" name="skip_probation" value="1"> No probation (existing staff)</label></div>
            </div></div>

        <div class="card"><div class="card-header"><h2 class="card-title">Users without an employee record ({{ $users->count() }})</h2>
            <label class="check small"><input type="checkbox" id="pick-all"> Select all</label></div>
            @error('users')<div class="card-body error">{{ $message }}</div>@enderror
            <div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable data-paging="false" data-searching="false" data-order='[[1,"asc"]]'>
                <thead><tr><th data-orderable="false"></th><th>Name</th><th>Email</th><th>Phone</th><th>Roles</th><th>Branches</th></tr></thead>
                <tbody>@foreach ($users as $u)
                    <tr><td><input type="checkbox" name="users[]" value="{{ $u->id }}" class="pick" aria-label="Select {{ $u->name }}" @checked(in_array($u->id, old('users', []), true))></td>
                        <td class="strong">{{ $u->name }}</td><td>{{ $u->email }}</td><td>{{ $u->phone }}</td>
                        <td class="small wrap">{{ $u->roles->pluck('name')->implode(', ') ?: '—' }}</td>
                        <td class="small">{{ ($userBranches[$u->id] ?? collect())->pluck('code')->implode(', ') ?: '—' }}</td></tr>
                @endforeach</tbody></table></div>
            <div class="card-body"><button class="btn btn-primary btn-sm">Create employee records</button>
                <span class="hint">They start off payroll with no salary. Open each record to add statutory and pay details, then put them on payroll.</span></div>
        </div>
    </form>
    <script>
        document.getElementById('pick-all')?.addEventListener('change', function (e) {
            document.querySelectorAll('input.pick').forEach(function (c) { c.checked = e.target.checked; });
        });
    </script>
    @endif
@endsection
