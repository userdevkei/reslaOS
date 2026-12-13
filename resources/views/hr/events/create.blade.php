@extends('layouts.app')
@section('title', $def['label'] . ' — ' . $emp->name)

@section('content')
    <div class="page-header"><div><a href="{{ route('hr.employees.show', [$emp, 'history']) }}" class="back-link"><x-icon name="arrow-left"/> Back to {{ $emp->name }}</a>
        <h1>{{ $def['label'] }}</h1><p>{{ $emp->name }} · {{ $emp->number }} · {{ $emp->job_title }} · {{ $emp->department?->name }} · {{ $emp->branch?->name }}</p></div></div>
    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif

    <form method="POST" action="{{ route('hr.events.store', $emp) }}" enctype="multipart/form-data" class="card" data-loading novalidate>
        @csrf <input type="hidden" name="type" value="{{ $type }}">
        <div class="card-body"><div class="form-grid">
            @include('partials.forms.field', ['name' => 'effective_date', 'label' => 'Effective date', 'type' => 'date', 'value' => today()->toDateString(), 'required' => true,
                'hint' => 'Future dates are applied automatically on the day after approval.'])
            @foreach ($def['fields'] as $f)
                @php $kind = config("hr.event_fields.{$f}"); $cur = $emp->getAttribute($f); $cur = $cur instanceof \DateTimeInterface ? $cur->format('Y-m-d') : $cur; @endphp
                @switch($kind)
                    @case('branch') @include('partials.forms.select', ['name' => "to[{$f}]", 'errorKey' => "to.{$f}", 'label' => 'New branch', 'options' => $branches, 'value' => $cur, 'empty' => '—']) @break
                    @case('department') @include('partials.forms.select', ['name' => "to[{$f}]", 'errorKey' => "to.{$f}", 'label' => 'New department', 'options' => $departments, 'value' => $cur, 'empty' => '—']) @break
                    @case('employee') @include('partials.forms.select', ['name' => "to[{$f}]", 'errorKey' => "to.{$f}", 'label' => 'New supervisor', 'options' => $staff->except($emp->id), 'value' => $cur, 'empty' => '—']) @break
                    @case('employment_type') @include('partials.forms.select', ['name' => "to[{$f}]", 'errorKey' => "to.{$f}", 'label' => 'Employment type', 'options' => config('hr.employment_types'), 'value' => $cur]) @break
                    @case('exit_reason') @include('partials.forms.select', ['name' => "to[{$f}]", 'errorKey' => "to.{$f}", 'label' => 'Reason', 'options' => config('hr.exit_reasons'), 'value' => $cur, 'empty' => 'Choose…', 'required' => true]) @break
                    @case('money')
                        @can('hr.sensitive')
                            @include('partials.forms.field', ['name' => "to[{$f}]", 'id' => 'f_to_' . $f, 'label' => 'New basic salary (KES)', 'type' => 'number', 'value' => '', 'hint' => 'Now KES ' . number_format((float) $cur, 2) . '. Approval limit applies to the new amount.'])
                        @endcan
                        @break
                    @case('date') @include('partials.forms.field', ['name' => "to[{$f}]", 'id' => 'f_to_' . $f, 'label' => ucfirst(str_replace('_', ' ', $f)), 'type' => 'date', 'value' => $cur, 'required' => in_array($f, ['exit_date'], true) && $type === 'notice']) @break
                    @default @include('partials.forms.field', ['name' => "to[{$f}]", 'id' => 'f_to_' . $f, 'label' => 'New ' . str_replace('_', ' ', $f), 'value' => $cur, 'maxlength' => 120])
                @endswitch
            @endforeach
            @include('partials.forms.field', ['name' => 'reason', 'label' => 'Reason / justification', 'type' => 'textarea', 'required' => true, 'maxlength' => 2000, 'full' => true])
            @include('partials.forms.field', ['name' => 'file', 'label' => 'Supporting letter (optional)', 'type' => 'file', 'hint' => 'Appointment, transfer or termination letter, show-cause, resignation.'])
        </div>
        @if ($type === 'exit')<div class="notice notice-warning mt-1"><x-icon name="alert"/><span>On the exit date the login is disabled, open sessions end, recurring pay items stop and an offboarding checklist task opens for HR.</span></div>@endif
        @if (in_array($type, ['suspension', 'notice', 'exit'], true))<div class="small muted mt-1">Follow due process (Employment Act ss.41, 43, 45): notice of the reason, a chance to respond with a witness, and a written decision. Attach the letters.</div>@endif
        </div>
        <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm">Submit for approval</button></div>
    </form>
@endsection
