@extends('layouts.app')
@section('title', 'Integrations')

@section('content')
    <div class="page-header">
        <div>
            <h1>Integrations</h1>
            <p>Email, SMS, WhatsApp, M-Pesa, maps and eTIMS connectors. Every connector has a mock driver so modules work before live credentials exist.</p>
        </div>
        <div class="header-actions">
            @can('integrations.logs')
                <a href="{{ route('integrations.logs') }}" class="btn btn-secondary"><x-icon name="activity"/> Logs</a>
                <a href="{{ route('integrations.webhooks') }}" class="btn btn-secondary btn-sm"><x-icon name="link"/> Webhooks</a>
                @can('integrations.logs')<a href="{{ route('integrations.email-suppressions.index') }}" class="btn btn-secondary btn-sm"><x-icon name="mail"/> Email suppressions</a>@endcan
            @endcan
            @can('api_clients.manage')
                <a href="{{ route('api-clients.index') }}" class="btn btn-secondary"><x-icon name="code"/> API clients</a>
            @endcan
        </div>
    </div>

    <div class="integration-grid">
        @foreach ($integrations as $key => $connector)
            @php
                $def    = $connector->definition();
                $health = ['ok' => ['success', 'Healthy'], 'error' => ['danger', 'Failing'], 'unknown' => ['neutral', 'Not tested']][$connector->status] ?? ['neutral', 'Not tested'];
            @endphp
            <div class="card integration-card">
                <div class="integration-head">
                    <span class="integration-icon"><x-icon :name="$def['icon'] ?? 'plug'"/></span>
                    <div>
                        <h2 class="card-title">{{ $def['label'] }}</h2>
                        <div class="muted small">{{ $def['drivers'][$connector->driver]['label'] ?? $connector->driver }}</div>
                    </div>
                </div>
                <p class="muted small integration-desc">{{ $def['description'] }}</p>
                <div class="integration-badges">
                    @if ($connector->enabled)<span class="badge badge-success">Enabled</span>@else<span class="badge">Disabled</span>@endif
                    @if ($connector->isMock())
                        <span class="badge badge-warning">Mock</span>
                    @elseif (! empty($def['drivers'][$connector->driver]['environments']))
                        <span class="badge {{ $connector->isLive() ? 'badge-danger' : 'badge-info' }}">{{ ucfirst($connector->environment) }}</span>
                    @endif
                    <span class="badge badge-{{ $health[0] }}">{{ $health[1] }}</span>
                </div>
                <div class="integration-foot">
                    <span class="muted small">Used by {{ $def['used_by'] ?? '—' }}</span>
                    <a href="{{ route('integrations.edit', $key) }}" class="btn btn-secondary btn-sm">
                        @can('integrations.manage')<x-icon name="sliders"/> Configure @else<x-icon name="eye"/> View @endcan
                    </a>
                </div>
                @if ($connector->last_checked_at)
                    <div class="muted small integration-checked">Last test {{ local_datetime($connector->last_checked_at) }}@if ($connector->last_error) — {{ \Illuminate\Support\Str::limit($connector->last_error, 80) }}@endif</div>
                @endif
            </div>
        @endforeach
    </div>

    <div class="card mt-3">
        <div class="card-header"><h2 class="card-title">REST API</h2></div>
        <div class="card-body">
            <p class="mb-3">Versioned endpoints under <code>{{ url('/api/v1') }}</code>, authenticated with API keys (scopes, IP allow-list, rate limit) and <code>Idempotency-Key</code> on payment/message calls.</p>
            <a href="{{ route('api.v1.openapi') }}" class="btn btn-secondary btn-sm" target="_blank" rel="noopener"><x-icon name="download"/> OpenAPI 3.1 spec</a>
        </div>
    </div>
@endsection
