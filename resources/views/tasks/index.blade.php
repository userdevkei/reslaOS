@extends('layouts.app')
@section('title', 'My tasks')

@section('content')
    <div class="page-header">
        <div>
            <h1>My tasks</h1>
            <p>Approvals and work waiting for you — assigned to you, or in the queue of a role you hold. Overdue items escalate automatically.</p>
        </div>
        <div class="header-actions">
            <span class="badge badge-info">{{ $counts['mine'] }} open</span>
            @if ($counts['overdue'])<span class="badge badge-danger">{{ $counts['overdue'] }} overdue</span>@endif
        </div>
    </div>

    @can('tasks.manage')
        <details class="card collapsible" @if ($errors->any()) open @endif>
            <summary class="card-header"><h2 class="card-title"><x-icon name="plus"/> New task</h2></summary>
            <form method="POST" action="{{ route('tasks.store') }}" class="card-body" data-loading novalidate>
                @csrf
                <div class="form-grid">
                    @include('partials.forms.field', ['name' => 'title', 'label' => 'Task', 'required' => true, 'maxlength' => 190, 'full' => true])
                    @include('partials.forms.select', ['name' => 'assignee_id', 'label' => 'Assign to', 'required' => true, 'empty' => 'Choose…', 'options' => $users->mapWithKeys(fn ($u) => [$u->id => $u->name]), 'attrs' => 'data-search'])
                    @include('partials.forms.select', ['name' => 'priority', 'label' => 'Priority', 'required' => true, 'value' => 'normal', 'options' => \App\Models\Task::PRIORITIES])
                    @include('partials.forms.field', ['name' => 'due_at', 'label' => 'Due', 'type' => 'datetime-local'])
                    @include('partials.forms.field', ['name' => 'body', 'label' => 'Details', 'type' => 'textarea', 'full' => true, 'maxlength' => 2000])
                </div>
                <div class="form-actions mt-2"><button type="submit" class="btn btn-primary"><x-icon name="check"/> Create task</button></div>
            </form>
        </details>
    @endcan

    <div class="card">
        <form id="task-filters" class="filters-inline" data-auto-submit>
            <div class="form-group">
                <label class="label" for="flt_status">Show</label>
                <select id="flt_status" name="status">
                    <option value="all" selected>All</option>
                    <option value="open">Open</option>
                    <option value="overdue">Overdue</option>
                    <option value="done">Done / cancelled</option>
                </select>
            </div>
            <div class="form-group">
                <label class="label" for="flt_type">Type</label>
                <select id="flt_type" name="type">
                    <option value="">All types</option>
                    @foreach (\App\Models\Task::TYPES as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
                </select>
            </div>
            @can('tasks.view_all')
                <div class="form-group">
                    <label class="label" for="flt_scope">Whose</label>
                    <select id="flt_scope" name="scope">
                        <option value="mine">Mine and my queues</option>
                        <option value="all">Everyone's</option>
                    </select>
                </div>
            @endcan
        </form>
        <div class="dt-wrap">
            <table class="table table-striped table-sm fs-sm" data-datatable data-ajax="{{ route('tasks.data') }}" data-filter-form="#task-filters">
                <thead>
                    <tr>
                        <th data-data="task">Task</th>
                        <th data-data="type">Type</th>
                        <th data-data="created">Created</th>
                        <th data-data="who" data-orderable="false">Assigned</th>
                        <th data-data="due">Due</th>
                        <th data-data="priority">Priority</th>
                        <th data-data="status">Status</th>
                        <th data-data="actions" data-orderable="false" data-searchable="false" data-class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
@endsection
