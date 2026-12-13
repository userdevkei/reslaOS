@extends('layouts.app')
@section('title', 'Restore test ' . $test->number)

@section('content')
    <div class="page-header"><div><a href="{{ route('backups.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to backups</a><h1>Restore test {{ $test->number }} {!! $test->statusBadge() !!}</h1>
        <p>{{ ucfirst($test->method) }} · backup {{ $test->backup?->number ?? '—' }} → {{ $test->target }} · {{ local_datetime($test->started_at) }} · {{ $test->duration_seconds !== null ? gmdate('H:i:s', $test->duration_seconds) : '—' }} · {{ $test->performer?->name ?? 'Schedule' }}</p></div></div>
    <div class="card"><div class="card-body stack-sm">
        @foreach ($test->checks ?? [] as [$label, $ok, $note])
            <div class="check-row"><span class="badge {{ $ok ? 'badge-success' : 'badge-danger' }}">{{ $ok ? 'Pass' : 'Fail' }}</span> <span class="strong">{{ $label }}</span>@if ($note)<span class="small muted">— {{ $note }}</span>@endif</div>
        @endforeach
        @if ($test->notes)<div class="msg-preview">{!! nl2br(e($test->notes)) !!}</div>@endif
        @if ($test->evidence)<a href="{{ route('backups.tests.file', $test) }}" target="_blank" class="btn btn-ghost btn-sm"><x-icon name="paperclip"/> {{ $test->evidence->original_name }}</a>@endif
    </div></div>
@endsection
