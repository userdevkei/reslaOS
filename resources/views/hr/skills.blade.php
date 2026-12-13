@extends('layouts.app')
@section('title', 'Skills matrix')

@section('content')
    <div class="page-header"><div><h1>Skills matrix</h1><p>Who holds which skill, licence or certificate — and when it expires.</p></div>
        <form method="GET" class="inline-form"><select name="skill" class="input input-sm" aria-label="Skill" onchange="this.form.submit()"><option value="">All skills</option>@foreach ($catalogue as $s)<option value="{{ $s->id }}" @selected($skill === $s->id)>{{ $s->name }} ({{ $s->holders_count }})</option>@endforeach</select></form></div>
    <div class="card"><div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable>
        <thead><tr><th>Skill</th><th>Employee</th><th>Branch</th><th>Level</th><th>Certificate</th><th>Expires</th></tr></thead>
        <tbody>@foreach ($matrix as $m)
            <tr><td class="strong">{{ $m->skill->name }}</td><td><a href="{{ route('hr.employees.show', [$m->employee, 'skills']) }}">{{ $m->employee->name }}</a></td><td>{{ $m->employee->branch?->name ?? '—' }}</td>
                <td>{{ $m->levelLabel() }}</td><td class="mono small">{{ $m->certificate_no ?? '—' }}</td>
                <td data-order="{{ $m->expires_on?->format('Ymd') }}" class="{{ $m->expires_on && $m->expires_on->lt(today()) ? 'text-danger strong' : '' }}">{{ $m->expires_on?->format('d M Y') ?? '—' }}</td></tr>
        @endforeach</tbody></table></div></div>
    @can('hr.settings')
        <form method="POST" action="{{ route('hr.skills.store') }}" class="card card-footer-bar inline-form" novalidate>@csrf
            <span class="strong small">Add to catalogue</span>
            <input type="text" name="name" class="input" placeholder="Skill / licence name" maxlength="120" required aria-label="Name">
            <select name="category" class="input input-sm" aria-label="Category">@foreach (['technical', 'licence', 'certification', 'language', 'soft'] as $c)<option value="{{ $c }}">{{ ucfirst($c) }}</option>@endforeach</select>
            <input type="hidden" name="requires_certificate" value="0"><label class="check small"><input type="checkbox" name="requires_certificate" value="1"> Needs a certificate</label>
            <button class="btn btn-primary btn-sm">Add</button></form>
    @endcan
@endsection
