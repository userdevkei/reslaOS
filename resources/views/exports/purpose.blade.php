@extends('layouts.app')
@section('title', 'Export purpose')
@section('content')
    <div class="page-header"><div><a href="{{ url()->previous() }}" class="back-link"><x-icon name="arrow-left"/> Back</a><h1>Why do you need this export?</h1>
        <p>This file contains personal data. The purpose is recorded in the audit log and printed on the file with your name and the time.</p></div></div>
    <form method="GET" action="{{ $action }}" class="card" style="max-width:640px" novalidate>
        @foreach ($params as $k => $v)
            @if (is_array($v))@foreach ($v as $vv)<input type="hidden" name="{{ $k }}[]" value="{{ $vv }}">@endforeach @else<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
        @endforeach
        <div class="card-body form-grid">
            @include('partials.forms.select', ['name' => 'export_purpose', 'label' => 'Purpose', 'options' => $purposes, 'required' => true, 'empty' => 'Choose…', 'full' => true])
            @include('partials.forms.field', ['name' => 'export_detail', 'label' => 'Details (required for Other)', 'maxlength' => 120, 'full' => true, 'placeholder' => 'e.g. November NSSF return'])
            @if ($error)<div class="span-2 error">Choose a purpose; “Other” needs a description.</div>@endif
        </div>
        <div class="card-body"><button class="btn btn-primary btn-sm">Export</button></div>
    </form>
@endsection
