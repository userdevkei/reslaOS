@extends('layouts.app')
@section('title', 'New employee')

@section('content')
    <div class="page-header"><div><a href="{{ route('hr.employees.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to employees</a><h1>New employee</h1>
        <p>Creates the employee master record and its hire event. Link a login now or later.</p></div></div>
    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>Please correct the highlighted fields.</span></div>@endif
    <form method="POST" action="{{ route('hr.employees.store') }}" class="stack" data-loading novalidate>
        @csrf
        @include('hr.employees.partials.form')
        <div class="form-actions"><button type="submit" class="btn btn-primary btn-sm"><x-icon name="check"/> Create employee</button></div>
    </form>
@endsection
