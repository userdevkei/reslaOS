@extends('layouts.app')
@section('title', 'Gate')
@section('content')
    @php($tabs = ['onsite' => 'On site now', 'in' => 'Record IN', 'exit' => 'Record OUT', 'today' => 'Log', 'passes' => 'Passes'])
    <div class="page-header">
        <div><h1>Gate</h1><p>Every vehicle and consignment in and out: who handed it over, to whom, when, its condition. Workshop and dispatch exits need a gate pass.</p></div>
        <form method="GET" class="inline-search"><input type="hidden" name="show" value="{{ $show }}">
            <select name="branch" aria-label="Branch" onchange="this.form.submit()"><option value="">All branches</option>@foreach ($branches as $id => $n)<option value="{{ $id }}" @selected($branch === $id)>{{ $n }}</option>@endforeach</select>
            @if ($show === 'today')<input type="date" name="date" class="input input-sm" value="{{ $day->toDateString() }}" onchange="this.form.submit()" aria-label="Date">@endif</form>
    </div>
    <div class="tabs">@foreach ($tabs as $k => $l)@if (! in_array($k, ['in', 'exit'], true) || auth()->user()->can('gate.record'))<a href="{{ route('gate.index', ['show' => $k, 'branch' => $branch]) }}" class="tab {{ $show === $k ? 'active' : '' }}">{{ $l }}</a>@endif @endforeach</div>

    @if ($show === 'onsite')
        <div class="card"><div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable data-order='[[2,"asc"]]'>
            <thead><tr><th>Registration</th><th>Purpose</th><th>In since</th><th>Brought by</th><th>Custody</th><th>For</th><th data-orderable="false"></th></tr></thead>
            <tbody>@foreach ($onsite as $m)<tr><td class="strong mono">{{ $m->registration }}</td><td>{{ \App\Models\GateMovement::PURPOSES[$m->purpose] ?? $m->purpose }}</td>
                <td data-order="{{ $m->occurred_at->format('YmdHi') }}">{{ local_datetime($m->occurred_at) }} <span class="muted small">({{ $m->occurred_at->diffForHumans(null, true) }})</span></td>
                <td class="small">{{ $m->driver_name }} {{ $m->driver_phone }}</td><td class="small">{{ $m->custody_to }}</td>
                <td class="small wrap">@if ($m->subject_type === (new \App\Models\ServiceJob)->getMorphClass() && $m->subject)<a href="{{ route('workshop.jobs.show', $m->subject_id) }}">{{ $m->subject->number }}</a> · {{ $states[$m->subject->status]['label'] ?? $m->subject->status }}@else{{ $m->description }}@endif</td>
                <td class="text-end">@can('gate.record')<a href="{{ route('gate.index', ['show' => 'exit', 'branch' => $m->branch_id, 'reg' => $m->registration]) }}" class="btn btn-secondary btn-sm">Out</a>@endcan</td></tr>@endforeach</tbody></table></div></div>

    @elseif ($show === 'in')
        <form method="POST" action="{{ route('gate.record') }}" enctype="multipart/form-data" class="card" novalidate>@csrf<input type="hidden" name="direction" value="in">
            <div class="card-body form-grid">
                @include('partials.forms.select', ['name' => 'branch_id', 'label' => 'Gate (branch)', 'options' => $branches, 'value' => $branch, 'required' => true])
                @include('partials.forms.select', ['name' => 'kind', 'label' => 'What', 'options' => ['vehicle' => 'Vehicle', 'goods' => 'Goods / parcel', 'visitor' => 'Visitor on foot'], 'value' => 'vehicle', 'required' => true])
                @include('partials.forms.select', ['name' => 'purpose', 'label' => 'Purpose', 'options' => \App\Models\GateMovement::PURPOSES, 'value' => 'service'])
                @include('partials.forms.field', ['name' => 'registration', 'label' => 'Registration', 'maxlength' => 15, 'placeholder' => 'KDA 123A'])
                @include('partials.forms.field', ['name' => 'description', 'label' => 'Description / consignment / delivery note no.', 'maxlength' => 255])
                @include('partials.forms.field', ['name' => 'driver_name', 'label' => 'Driver / person', 'maxlength' => 120])
                @include('partials.forms.field', ['name' => 'driver_id_no', 'label' => 'ID no.', 'maxlength' => 30])
                @include('partials.forms.field', ['name' => 'driver_phone', 'label' => 'Phone', 'maxlength' => 30])
                @include('partials.forms.field', ['name' => 'custody_to', 'label' => 'Handed to (staff)', 'maxlength' => 120])
                @include('partials.forms.field', ['name' => 'odometer', 'label' => 'Odometer', 'type' => 'number'])
                @include('partials.forms.select', ['name' => 'fuel_level', 'label' => 'Fuel', 'options' => \App\Models\GateMovement::FUEL, 'empty' => '—'])
                @include('partials.forms.field', ['name' => 'seal_no', 'label' => 'Seal no.', 'maxlength' => 40])
                @include('partials.forms.select', ['name' => 'condition', 'label' => 'Condition', 'options' => ['ok' => 'No damage seen', 'damage' => 'Damage noted'], 'value' => 'ok'])
                @include('partials.forms.field', ['name' => 'condition_notes', 'label' => 'Condition notes', 'type' => 'textarea', 'maxlength' => 2000, 'full' => true])
                <div class="form-group span-2"><label class="label">Photos</label><input type="file" name="photos[]" class="input" accept="image/*" capture="environment" multiple></div>
                <div class="span-2">@include('workshop.partials.signature', ['name' => 'signature', 'label' => 'Driver signs'])</div>
            </div>
            <div class="card-body"><button class="btn btn-primary btn-sm">Record IN</button> <span class="hint">Workshop vehicles are checked in on their job card, which records the gate IN too.</span></div></form>

    @elseif ($show === 'exit')
        @if ($openJob)
            @php($pending = $openJob->gatePasses()->where('status', 'issued')->first())
            <div class="alert {{ $pending ? 'alert-success' : 'alert-error' }} mb-1">
                {{ $openJob->vehicle?->registration }} is on site for job <a href="{{ route('workshop.jobs.show', $openJob) }}" class="strong">{{ $openJob->number }}</a>
                ({{ $states[$openJob->status]['label'] ?? $openJob->status }}).
                @if ($pending) Gate pass <span class="strong mono">{{ $pending->number }}</span> is ready — enter it below.
                @elseif ($openJob->status === 'released') It was released but its pass is used, void or expired — the service desk must issue a new pass.
                @else It cannot leave until the workshop releases it on the job card; release issues the gate pass.@can('gate.override') Only override for an emergency — security is alerted.@endcan
                @endif
            </div>
        @endif
        <form method="POST" action="{{ route('gate.record') }}" enctype="multipart/form-data" class="card" novalidate>@csrf<input type="hidden" name="direction" value="out">
            @if ($pass)<div class="card-header"><h2 class="card-title">Pass {{ $pass->number }}</h2>{!! $pass->statusBadge() !!}</div>
                <div class="card-body small">{{ $pass->description }}{{ $pass->issued_to ? ' · to ' . $pass->issued_to : '' }} · issued by {{ $pass->issuer?->name }} {{ local_datetime($pass->created_at) }}
                    @if ($pass->registration)<div style="font-size:1.6rem" class="strong mono mt-1">{{ $pass->registration }}</div><div class="hint">Check the plate on the vehicle matches before letting it out.</div>@endif</div>@endif
            <div class="card-body form-grid">
                @include('partials.forms.select', ['name' => 'branch_id', 'label' => 'Gate (branch)', 'options' => $branches, 'value' => $pass?->branch_id ?? $branch, 'required' => true])
                @include('partials.forms.field', ['name' => 'pass', 'label' => 'Gate pass no. (or scan its QR)', 'value' => $pass?->number ?? (isset($pending) ? $pending?->number : null), 'maxlength' => 60, 'placeholder' => 'GP-2026-00001'])
                @include('partials.forms.select', ['name' => 'kind', 'label' => 'What', 'options' => ['vehicle' => 'Vehicle', 'goods' => 'Goods / parcel', 'visitor' => 'Visitor on foot'], 'value' => $pass?->kind ?? 'vehicle', 'required' => true])
                @include('partials.forms.select', ['name' => 'purpose', 'label' => 'Purpose', 'options' => \App\Models\GateMovement::PURPOSES, 'value' => $pass ? ($pass->kind === 'goods' ? 'delivery' : 'service') : 'other'])
                @include('partials.forms.field', ['name' => 'registration', 'label' => 'Registration (as seen)', 'value' => request('reg'), 'maxlength' => 15])
                @include('partials.forms.field', ['name' => 'description', 'label' => 'Description', 'maxlength' => 255])
                @include('partials.forms.field', ['name' => 'driver_name', 'label' => 'Driver / person leaving', 'value' => $pass?->issued_to, 'maxlength' => 120])
                @include('partials.forms.field', ['name' => 'driver_id_no', 'label' => 'ID no.', 'maxlength' => 30])
                @include('partials.forms.field', ['name' => 'custody_from', 'label' => 'Released by (staff)', 'maxlength' => 120])
                @include('partials.forms.field', ['name' => 'odometer', 'label' => 'Odometer', 'type' => 'number'])
                @include('partials.forms.field', ['name' => 'seal_no', 'label' => 'Seal no.', 'maxlength' => 40])
                @can('gate.override')@include('partials.forms.field', ['name' => 'override_reason', 'label' => 'No pass? Reason it may leave (security is alerted)', 'maxlength' => 255, 'full' => true])@endcan
                <div class="form-group span-2"><label class="label">Photos</label><input type="file" name="photos[]" class="input" accept="image/*" capture="environment" multiple></div>
                <div class="span-2">@include('workshop.partials.signature', ['name' => 'signature', 'label' => 'Person leaving signs'])</div>
            </div>
            <div class="card-body"><button class="btn btn-primary btn-sm">Record OUT</button></div></form>

    @elseif ($show === 'today')
        <div class="card"><div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable data-order='[[0,"desc"]]'>
            <thead><tr><th>Time</th><th>Dir.</th><th>Registration / item</th><th>Purpose</th><th>Driver</th><th>Custody</th><th>Pass</th><th>Condition</th><th>By</th><th data-orderable="false">Evidence</th></tr></thead>
            <tbody>@foreach ($log as $m)<tr class="{{ $m->override ? 'text-danger' : '' }}"><td data-order="{{ $m->occurred_at->format('YmdHis') }}">{{ $m->occurred_at->format('H:i') }}</td>
                <td><span class="badge badge-{{ $m->direction === 'in' ? 'info' : 'success' }}">{{ strtoupper($m->direction) }}</span></td>
                <td><span class="strong mono">{{ $m->registration }}</span><div class="small wrap">{{ $m->description }}</div></td><td class="small">{{ \App\Models\GateMovement::PURPOSES[$m->purpose] ?? $m->purpose }}</td>
                <td class="small">{{ $m->driver_name }}{{ $m->driver_id_no ? ' · ' . $m->driver_id_no : '' }}</td><td class="small">{{ $m->custody_from }} → {{ $m->custody_to }}</td>
                <td class="small">{{ $m->pass?->number }}@if ($m->override)<div class="strong">No pass: {{ $m->override_reason }}</div>@endif</td>
                <td class="small wrap">{{ $m->condition === 'damage' ? 'Damage: ' . $m->condition_notes : 'OK' }}{{ $m->odometer ? ' · ' . number_format($m->odometer) . ' km' : '' }}{{ $m->seal_no ? ' · seal ' . $m->seal_no : '' }}</td>
                <td class="small">{{ $m->recorder?->name }}</td>
                <td><div class="photo-strip">@foreach ($m->photos as $p)<a href="{{ route('gate.evidence', [$m, $p]) }}" target="_blank"><img src="{{ route('gate.evidence', [$m, $p]) }}" alt="Photo" loading="lazy"></a>@endforeach
                    @if ($m->signature_file_id)<a href="{{ route('gate.evidence', [$m, $m->signature_file_id]) }}" target="_blank" class="small">Signed</a>@endif</div></td></tr>@endforeach</tbody></table></div></div>

    @else
        @can('gate.passes')<div class="mb-1"><details class="inline-pop inline-pop-wide"><summary class="btn btn-primary btn-sm"><x-icon name="plus"/> Manual pass</summary>
            <form method="POST" action="{{ route('gate.passes.store') }}" class="inline-pop-body" target="_blank" novalidate>@csrf
                <div class="form-grid">
                    <div class="form-group"><label class="label">Branch</label><select name="branch_id" class="input input-sm" required>@foreach ($branches as $id => $n)<option value="{{ $id }}" @selected($branch === $id)>{{ $n }}</option>@endforeach</select></div>
                    <div class="form-group"><label class="label">Kind</label><select name="kind" class="input input-sm"><option value="vehicle">Vehicle</option><option value="goods">Goods</option></select></div>
                    <div class="form-group"><label class="label">Registration</label><input type="text" name="registration" class="input" maxlength="15"></div>
                    <div class="form-group"><label class="label">Released to</label><input type="text" name="issued_to" class="input" maxlength="120"></div>
                    <div class="form-group span-2"><label class="label">What and why</label><input type="text" name="description" class="input" maxlength="255" required placeholder="Company vehicle KDA… to Mombasa branch"></div>
                </div><button class="btn btn-primary btn-sm mt-1">Issue and print</button></form></details></div>@endcan
        <div class="card"><div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable data-order='[[1,"desc"]]'>
            <thead><tr><th>Pass</th><th>Issued</th><th>Kind</th><th>Registration</th><th>Description</th><th>To</th><th>Status</th><th data-orderable="false"></th></tr></thead>
            <tbody>@foreach ($passes as $p)<tr><td><a href="{{ route('gate.passes.pdf', $p) }}" target="_blank" class="mono">{{ $p->number }}</a></td><td data-order="{{ $p->created_at->format('YmdHis') }}">{{ local_datetime($p->created_at) }}<div class="muted small">{{ $p->issuer?->name }}</div></td>
                <td>{{ ucfirst($p->kind) }}</td><td class="mono strong">{{ $p->registration }}</td><td class="small wrap">{{ $p->description }}</td><td class="small">{{ $p->issued_to }}</td><td>{!! $p->statusBadge() !!}</td>
                <td class="text-end">@if ($p->status === 'issued')@can('gate.passes')<details class="inline-pop"><summary class="btn btn-ghost btn-sm">Void</summary>
                    <form method="POST" action="{{ route('gate.passes.void', $p) }}" class="inline-pop-body">@csrf<input type="text" name="reason" class="input" maxlength="255" required placeholder="Reason"><button class="btn btn-secondary btn-sm">Void</button></form></details>@endcan @endif</td></tr>@endforeach</tbody></table></div></div>
    @endif
@endsection
