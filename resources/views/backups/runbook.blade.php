@extends('layouts.app')
@section('title', 'Recovery runbook')

@section('content')
    <div class="page-header"><div><a href="{{ route('backups.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to backups</a><h1>Recovery runbook</h1>
        <p>Print it and keep a copy with the backup key — when the server is down, this page is too.</p></div>
        <a href="{{ route('backups.runbook', ['pdf' => 1]) }}" target="_blank" class="btn btn-primary btn-sm"><x-icon name="file-text"/> PDF</a></div>
    <div class="card"><div class="card-body prose">@include('backups.partials.runbook')</div></div>
@endsection
