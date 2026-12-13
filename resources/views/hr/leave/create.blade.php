@extends('layouts.app')
@section('title', 'Request leave')

@section('content')
    <div class="page-header"><div><a href="{{ url()->previous() }}" class="back-link"><x-icon name="arrow-left"/> Back</a><h1>Request leave</h1>
        <p>{{ $emp->name }} · approver: {{ app(\App\Services\Hr\LeaveService::class)->supervisorUser($emp)?->name ?? 'HR (no active supervisor login)' }}</p></div></div>
    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif

    <div class="card"><div class="card-body">@include('hr.leave.partials.balances', ['summary' => $summary])</div></div>

    <form method="POST" action="{{ route('hr.leave.store') }}" enctype="multipart/form-data" class="card" data-loading novalidate id="leave-form">
        @csrf
        @if ($staff->isNotEmpty())<input type="hidden" name="employee_id" value="{{ $emp->id }}">@endif
        <div class="card-body"><div class="form-grid">
            @include('partials.forms.select', ['name' => 'leave_type_id', 'label' => 'Type', 'options' => $types->mapWithKeys(fn ($t) => [$t->id => $t->name . ' — ' . $t->payLabel()]), 'required' => true, 'attrs' => 'data-leave-type'])
            @include('partials.forms.field', ['name' => 'start_date', 'label' => 'First day', 'type' => 'date', 'value' => today()->toDateString(), 'required' => true])
            @include('partials.forms.field', ['name' => 'end_date', 'label' => 'Last day', 'type' => 'date', 'value' => today()->toDateString(), 'required' => true])
            @include('partials.forms.switch', ['name' => 'half_day', 'label' => 'Half day', 'hint' => 'Only when first and last day are the same.'])
            <div class="form-group span-2"><div class="notice notice-info" data-leave-preview><x-icon name="calendar"/><span>Pick dates to see the days counted.</span></div></div>
            @include('partials.forms.select', ['name' => 'reliever_id', 'label' => 'Reliever', 'options' => $colleagues, 'empty' => 'None'])
            @include('partials.forms.field', ['name' => 'contact_while_away', 'label' => 'Contact while away', 'maxlength' => 60])
            @include('partials.forms.field', ['name' => 'reason', 'label' => 'Reason / handover notes', 'type' => 'textarea', 'maxlength' => 1000, 'full' => true])
            @include('partials.forms.field', ['name' => 'file', 'label' => 'Supporting document', 'type' => 'file', 'hint' => 'Required for sick, maternity, paternity and pre-adoptive leave.'])
            @include('partials.forms.switch', ['name' => 'document_later', 'label' => 'I will bring the document later'])
        </div></div>
        <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm"><x-icon name="send"/> Submit</button></div>
    </form>
@endsection

@push('scripts')
<script>
    (function () {
        var f = document.getElementById('leave-form'), out = f.querySelector('[data-leave-preview] span'), t;
        function run() {
            var p = new URLSearchParams({leave_type_id: f.leave_type_id.value, start_date: f.start_date.value, end_date: f.end_date.value,
                half_day: f.querySelector('input[type=checkbox][name=half_day]').checked ? 1 : 0});
            if (!f.leave_type_id.value || !f.start_date.value || !f.end_date.value) return;
            fetch('{{ route('hr.leave.preview') }}?' + p, {headers: {Accept: 'application/json'}, credentials: 'same-origin'}).then(function (r) { return r.json(); }).then(function (d) {
                out.textContent = d.days + (d.calendar ? ' calendar' : ' working') + ' day(s)' + (d.holidays && d.holidays.length ? ' — excludes ' + d.holidays.join(', ') : '') + '.';
            }).catch(function () {});
        }
        f.addEventListener('change', function () { clearTimeout(t); t = setTimeout(run, 150); });
        run();
    })();
</script>
@endpush
