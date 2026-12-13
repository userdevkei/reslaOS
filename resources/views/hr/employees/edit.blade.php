@extends('layouts.app')
@section('title', 'Edit ' . $emp->name)

@section('content')
    <div class="page-header"><div><a href="{{ route('hr.employees.show', $emp) }}" class="back-link"><x-icon name="arrow-left"/> Back to {{ $emp->name }}</a><h1>Edit {{ $emp->name }}</h1>
        <p>Branch, department, supervisor, job title, salary and status change through <a href="{{ route('hr.employees.show', [$emp, 'history']) }}">HR events</a> so each change is approved and dated.</p></div></div>
    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>Please correct the highlighted fields.</span></div>@endif
    <form method="POST" action="{{ route('hr.employees.update', $emp) }}" class="stack" data-loading novalidate>
        @csrf @method('PUT')
        @include('hr.employees.partials.form')
        <div class="form-actions"><button type="submit" class="btn btn-primary btn-sm"><x-icon name="check"/> Save</button></div>
    </form>
@endsection
