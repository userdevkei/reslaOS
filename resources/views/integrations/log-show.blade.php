@extends('layouts.app')
@section('title', 'Integration call')

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('integrations.logs') }}" class="back-link"><x-icon name="arrow-left"/> Back to logs</a>
            <h1 class="mono">{{ $log->operation }}</h1>
            <p>{{ config("integrations.connectors.{$log->integration}.label", $log->integration) }} · {{ local_datetime($log->created_at) }}</p>
        </div>
        <span class="badge badge-{{ $log->status === 'success' ? 'success' : 'danger' }}">{{ ucfirst($log->status) }}</span>
    </div>

    <div class="grid grid-2">
        <div class="stack">
            <div class="card">
                <div class="card-header"><h2 class="card-title">Request</h2></div>
                <div class="card-body">
                    @if ($log->method || $log->url)<p class="mono small break-all">{{ $log->method }} {{ $log->url }}</p>@endif
                    @if ($log->request)<pre class="code-block">{{ $log->request }}</pre>@else<p class="muted mb-0">No body.</p>@endif
                </div>
            </div>
            <div class="card">
                <div class="card-header"><h2 class="card-title">Response</h2></div>
                <div class="card-body">
                    @if ($log->error)<div class="alert alert-error mb-3"><x-icon name="alert"/><span>{{ $log->error }}</span></div>@endif
                    @if ($log->response)<pre class="code-block">{{ $log->response }}</pre>@else<p class="muted mb-0">No body recorded.</p>@endif
                </div>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h2 class="card-title">Details</h2></div>
            <div class="card-body">
                <dl class="kv">
                    <dt>Direction</dt><dd>{{ ucfirst($log->direction) }}</dd>
                    <dt>Environment</dt><dd>{{ $log->environment ?? '—' }}</dd>
                    <dt>HTTP status</dt><dd>{{ $log->http_status ?? '—' }}</dd>
                    <dt>Duration</dt><dd>{{ $log->duration_ms !== null ? $log->duration_ms . ' ms' : '—' }}</dd>
                    <dt>Correlation ID</dt><dd class="mono break-all">{{ $log->correlation_id ?? '—' }}</dd>
                    <dt>API client</dt><dd>{{ $log->api_client_id ? (\App\Models\ApiClient::find($log->api_client_id)?->name ?? $log->api_client_id) : '—' }}</dd>
                </dl>
                <p class="hint mt-2">Passwords, tokens, keys and secrets are replaced with [redacted] before logging.</p>
            </div>
        </div>
    </div>
@endsection
