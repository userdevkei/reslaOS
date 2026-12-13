@extends('layouts.app')
@section('title', 'Webhook event')

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('integrations.webhooks') }}" class="back-link"><x-icon name="arrow-left"/> Back to webhook events</a>
            <h1>{{ config("integrations.connectors.{$event->integration}.label", $event->integration) }} · <span class="mono">{{ $event->event ?: 'default' }}</span></h1>
            <p>Received {{ local_datetime($event->received_at) }} from {{ $event->ip_address ?? 'unknown IP' }}</p>
        </div>
        <div class="header-actions">
            <span class="badge badge-{{ ['processed' => 'success', 'failed' => 'danger', 'received' => 'warning', 'stored' => 'info'][$event->status] ?? 'neutral' }}">{{ ucfirst($event->status) }}</span>
            @include('integrations.partials.webhook-actions', ['event' => $event])
        </div>
    </div>

    <div class="grid grid-2">
        <div class="card">
            <div class="card-header"><h2 class="card-title">Payload</h2></div>
            <div class="card-body"><pre class="code-block">{{ json_encode($event->payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre></div>
        </div>
        <div class="card">
            <div class="card-header"><h2 class="card-title">Details</h2></div>
            <div class="card-body">
                <dl class="kv">
                    <dt>External ID</dt><dd class="mono break-all">{{ $event->external_id }}</dd>
                    <dt>Signature</dt><dd>{{ $event->signature_valid === null ? 'n/a (token-protected URL)' : ($event->signature_valid ? 'Valid' : 'Invalid') }}</dd>
                    <dt>Attempts</dt><dd>{{ $event->attempts }}</dd>
                    <dt>Processed</dt><dd>{{ local_datetime($event->processed_at) }}</dd>
                    <dt>Error</dt><dd class="break-all">{{ $event->error ?? '—' }}</dd>
                </dl>
            </div>
        </div>
    </div>
@endsection
