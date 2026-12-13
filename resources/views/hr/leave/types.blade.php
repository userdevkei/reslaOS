@extends('layouts.app')
@section('title', 'Leave types & public holidays')

@section('content')
    <div class="page-header"><div><a href="{{ route('hr.leave.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to leave</a><h1>Leave types & public holidays</h1>
        <p>Seeded with Employment Act 2007 minimums: 21 working days annual (after 12 months, accrued 1.75/month), 7 days full + 7 days half-pay sick (after 2 months),
            90 days maternity, 14 days paternity, 30 days pre-adoptive. A CBA or contract may give more, never less.</p></div></div>
    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif
    <div class="card"><div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable>
        <thead><tr><th>Code</th><th>Name</th><th data-class="text-end">Days/yr</th><th>Accrual</th><th>Counts</th><th>Pay</th><th data-class="text-end">Carry max</th><th data-class="text-end">Max/request</th><th>Min service</th><th>For</th><th>Doc</th><th>Status</th><th data-orderable="false"></th></tr></thead>
        <tbody>@foreach ($types as $t)
            <tr class="{{ $t->is_active ? '' : 'row-muted' }}"><td class="mono">{{ $t->code }}</td><td class="strong">{{ $t->name }}</td><td>{{ (float) $t->days_per_year }}</td><td>{{ ucfirst($t->accrual) }}</td>
                <td>{{ $t->working_days ? 'Working days' : 'Calendar days' }}</td><td>{{ $t->payLabel() }}</td><td>{{ (float) $t->carry_forward_max }}</td><td>{{ $t->max_per_request ?? '—' }}</td>
                <td>{{ $t->min_service_months ? $t->min_service_months . ' mo' : '—' }}</td><td>{{ $t->sex ? ucfirst($t->sex) : 'All' }}</td><td>{{ $t->requires_document ? 'Yes' : '' }}</td>
                <td>{!! $t->is_active ? '<span class="badge badge-success">Active</span>' : '<span class="badge">Off</span>' !!}</td>
                <td><details class="inline-pop inline-pop-wide"><summary class="btn btn-ghost btn-sm">Edit</summary>
                    <form method="POST" action="{{ route('hr.leave.types.update', $t) }}" class="inline-pop-body" novalidate>@csrf @method('PUT')@include('hr.leave.partials.type-form', ['t' => $t])</form></details></td></tr>
        @endforeach</tbody></table></div></div>
    <details class="card"><summary class="card-header"><h2 class="card-title"><x-icon name="plus"/> Add a leave type</h2></summary>
        <form method="POST" action="{{ route('hr.leave.types.store') }}" class="card-body" novalidate>@csrf @include('hr.leave.partials.type-form', ['t' => new \App\Models\LeaveType(['accrual' => 'annual', 'working_days' => true, 'pay_rate' => 1, 'is_active' => true, 'sort' => 50])])</form></details>

    <div class="card">
        <div class="card-header"><h2 class="card-title">Public holidays</h2>
            <form method="POST" action="{{ route('hr.leave.holidays.seed') }}" class="inline-form">@csrf<input type="number" name="year" value="{{ now()->year + (now()->month === 12 ? 1 : 0) }}" class="input" style="max-width:90px" aria-label="Year"><button class="btn btn-secondary btn-sm">Add Kenya's fixed holidays</button></form></div>
        <div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable data-order='[[0,"asc"]]'>
            <thead><tr><th>Date</th><th>Day</th><th>Holiday</th><th data-orderable="false"></th></tr></thead>
            <tbody>@foreach ($holidays as $h)
                <tr><td data-order="{{ $h->date->format('Ymd') }}">{{ $h->date->format('d M Y') }}</td><td>{{ $h->date->format('l') }}</td><td>{{ $h->name }}</td>
                    <td class="text-end"><form method="POST" action="{{ route('hr.leave.holidays.destroy', $h) }}" data-confirm="Remove {{ $h->name }}?">@csrf @method('DELETE')<button class="btn btn-ghost btn-sm">Remove</button></form></td></tr>
            @endforeach</tbody></table></div>
        <form method="POST" action="{{ route('hr.leave.holidays.store') }}" class="card-footer-bar inline-form" novalidate>@csrf
            <input type="date" name="date" class="input" required aria-label="Date"><input type="text" name="name" class="input" placeholder="e.g. Idd-ul-Fitr (gazetted)" maxlength="80" required aria-label="Name">
            <button class="btn btn-primary btn-sm" type="submit"><x-icon name="plus"/> Add</button></form>
    </div>
@endsection
