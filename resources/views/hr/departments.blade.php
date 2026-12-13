@extends('layouts.app')
@section('title', 'Departments')

@section('content')
    <div class="page-header"><div><h1>Departments</h1><p>Used for reporting lines, the leave calendar, payroll cost centres and staff lists.</p></div>
        <a href="{{ route('hr.skills') }}" class="btn btn-secondary btn-sm">Skills catalogue</a></div>
    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif
    <div class="card"><div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable>
        <thead><tr><th>Code</th><th>Department</th><th>Part of</th><th>Head</th><th>Cost centre</th><th data-class="text-end">Staff</th><th>Status</th><th data-orderable="false"></th></tr></thead>
        <tbody>@foreach ($departments as $d)
            <tr class="{{ $d->is_active ? '' : 'row-muted' }}"><td class="mono">{{ $d->code }}</td><td class="strong">{{ $d->name }}</td><td>{{ $d->parent?->name ?? '—' }}</td><td>{{ $d->head?->name ?? '—' }}</td>
                <td class="mono small">{{ $d->cost_centre ?? '—' }}</td><td>{{ $d->employees_count }}</td><td>{!! $d->is_active ? '<span class="badge badge-success">Active</span>' : '<span class="badge">Inactive</span>' !!}</td>
                <td><details class="inline-pop"><summary class="btn btn-ghost btn-sm">Edit</summary>
                    <form method="POST" action="{{ route('hr.departments.update', $d) }}" class="inline-pop-body stack-sm">@csrf @method('PUT')
                        <input type="text" name="code" class="input" value="{{ $d->code }}" maxlength="20" aria-label="Code"><input type="text" name="name" class="input" value="{{ $d->name }}" maxlength="120" aria-label="Name">
                        <select name="parent_id" class="input input-sm" aria-label="Parent"><option value="">— top level —</option>@foreach ($departments->where('id', '!=', $d->id) as $p)<option value="{{ $p->id }}" @selected($d->parent_id === $p->id)>{{ $p->name }}</option>@endforeach</select>
                        <select name="head_employee_id" class="input input-sm" aria-label="Head"><option value="">— head —</option>@foreach ($staff as $id => $n)<option value="{{ $id }}" @selected($d->head_employee_id === $id)>{{ $n }}</option>@endforeach</select>
                        <input type="text" name="cost_centre" class="input" value="{{ $d->cost_centre }}" maxlength="30" placeholder="Cost centre" aria-label="Cost centre">
                        <input type="hidden" name="is_active" value="0"><label class="check small"><input type="checkbox" name="is_active" value="1" @checked($d->is_active)> Active</label>
                        <button class="btn btn-primary btn-sm">Save</button></form></details></td></tr>
        @endforeach</tbody></table></div>
        <form method="POST" action="{{ route('hr.departments.store') }}" class="card-footer-bar inline-form" novalidate>@csrf
            <input type="text" name="code" class="input" placeholder="Code e.g. PARTS" maxlength="20" required aria-label="Code" style="max-width:140px">
            <input type="text" name="name" class="input" placeholder="Name" maxlength="120" required aria-label="Name">
            <select name="parent_id" class="input input-sm" aria-label="Parent"><option value="">— top level —</option>@foreach ($departments as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select>
            <input type="text" name="cost_centre" class="input" placeholder="Cost centre" maxlength="30" aria-label="Cost centre" style="max-width:140px">
            <button class="btn btn-primary btn-sm"><x-icon name="plus"/> Add department</button></form></div>
@endsection
