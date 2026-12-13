@extends('layouts.app')
@section('title', 'Check in a vehicle')
@section('content')
    <div class="page-header"><div><a href="{{ route('workshop.jobs.index') }}" class="back-link"><x-icon name="arrow-left"/> Workshop</a><h1>Step 1 — Check in a vehicle</h1>
        <p>Customer, vehicle and their request. Untick “vehicle is here now” only to book ahead.</p></div></div>
    @if (! $customer)
        <form method="GET" class="card"><div class="card-body form-grid">
            <div class="form-group span-2"><label class="label" for="jc">Customer</label><select id="jc" name="customer" data-remote="{{ route('customers.search') }}" data-placeholder="Name, code, phone…" onchange="this.form.submit()"><option value="">Name, code, phone…</option></select>
                <span class="hint">New customer? @can('customers.manage')<a href="{{ route('customers.create') }}">Create them</a> first.@endcan</span></div>
        </div></form>
    @else
        <form method="POST" action="{{ route('workshop.jobs.store') }}" class="card" novalidate>@csrf
            <input type="hidden" name="customer_id" value="{{ $customer->id }}">
            <div class="card-header"><h2 class="card-title">{{ $customer->name }} <span class="muted small mono">{{ $customer->code }}</span></h2><a href="{{ route('workshop.jobs.create') }}" class="btn btn-ghost btn-sm">Change customer</a></div>
            <div class="card-body form-grid">
                @include('partials.forms.select', ['name' => 'customer_vehicle_id', 'label' => 'Vehicle', 'options' => $customer->vehicles->where('is_active', true)->mapWithKeys(fn ($v) => [$v->id => $v->label()])->all(), 'value' => $vehicleId, 'empty' => 'New vehicle — enter below'])
                @include('partials.forms.field', ['name' => 'registration', 'label' => 'Registration (new vehicle)', 'maxlength' => 15, 'placeholder' => 'KDA 123A'])
                @include('partials.forms.field', ['name' => 'vin', 'label' => 'Chassis / VIN (new vehicle)', 'maxlength' => 30])
                @include('partials.forms.select', ['name' => 'job_type', 'label' => 'Job type', 'options' => \App\Models\ServiceJob::TYPES, 'value' => 'service', 'required' => true])
                @include('partials.forms.select', ['name' => 'warehouse_id', 'label' => 'Workshop / parts from', 'options' => $warehouses, 'required' => true])
                @include('partials.forms.select', ['name' => 'advisor_id', 'label' => 'Service advisor', 'options' => $advisors, 'value' => auth()->id(), 'empty' => 'Me'])
                @include('partials.forms.field', ['name' => 'booked_for', 'label' => 'Booked for', 'type' => 'datetime-local', 'value' => now()->format('Y-m-d\TH:i')])
                @include('partials.forms.field', ['name' => 'promised_at', 'label' => 'Promised ready', 'type' => 'datetime-local'])
                @include('partials.forms.field', ['name' => 'contact_name', 'label' => 'Contact / driver', 'maxlength' => 120])
                @include('partials.forms.field', ['name' => 'contact_phone', 'label' => 'Contact phone', 'value' => $customer->phone, 'maxlength' => 30])
                @include('partials.forms.select', ['name' => 'priority', 'label' => 'Priority', 'options' => ['normal' => 'Normal', 'urgent' => 'Urgent (vehicle off road)'], 'value' => 'normal'])
                @include('partials.forms.field', ['name' => 'complaint', 'label' => 'Customer request / complaint (their words)', 'type' => 'textarea', 'maxlength' => 3000, 'required' => true, 'full' => true])
                <label class="check small span-2"><input type="hidden" name="arrive_now" value="0"><input type="checkbox" name="arrive_now" value="1" checked> Vehicle is here now — go to check-in</label>
            </div>
            <div class="card-body"><button class="btn btn-primary btn-sm">Continue to check-in</button></div>
        </form>
    @endif
@endsection
