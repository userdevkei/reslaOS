@extends('layouts.app')
@section('title', 'Audit entry #' . number_format($log->seq))

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ $back }}" class="back-link"><x-icon name="arrow-left"/> Back to audit logs</a>
            <h1>{{ $log->description }}</h1>
            <p>Entry #{{ number_format($log->seq) }} · {{ local_datetime($log->created_at) }}</p>
        </div>
        <span class="badge badge-{{ $log->event_tone }}">{{ $log->event_label }}</span>
    </div>

    <div class="grid grid-2">
        <div class="stack">
            <div class="card">
                <div class="card-header"><h2 class="card-title">What changed</h2></div>
                @php
                    $fields = $log->changedFields();
                    $old = $log->old_values ?? [];
                    $new = $log->new_values ?? [];
                @endphp
                @if (empty($fields))
                    <div class="empty">No field changes recorded for this event.</div>
                @else
                    <div class="dt-wrap">
                        <table class="table table-striped table-sm fs-sm diff-table" data-datatable>
                            <thead><tr><th>Field</th><th>Before</th><th>After</th></tr></thead>
                            <tbody>
                            @foreach ($fields as $field)
                                @php
                                    $before = \App\Models\AuditLog::display($old[$field] ?? null);
                                    $after  = \App\Models\AuditLog::display($new[$field] ?? null);
                                @endphp
                                <tr>
                                    <td>{{ \Illuminate\Support\Str::headline($field) }}<div class="muted small mono">{{ $field }}</div></td>
                                    <td class="{{ array_key_exists($field, $old) ? 'diff-old' : '' }}">
                                        @if ($before === null)<span class="muted">—</span>@else<pre>{{ $before }}</pre>@endif
                                    </td>
                                    <td class="{{ array_key_exists($field, $new) ? 'diff-new' : '' }}">
                                        @if ($after === null)<span class="muted">—</span>@else<pre>{{ $after }}</pre>@endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            @if (! empty($log->meta))
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Additional details</h2></div>
                    <div class="card-body"><pre class="code-block">{{ \App\Models\AuditLog::display($log->meta) }}</pre></div>
                </div>
            @endif
        </div>

        <div class="stack">
            <div class="card">
                <div class="card-header"><h2 class="card-title">Who, when, where</h2></div>
                <div class="card-body">
                    <dl class="kv">
                        <dt>User</dt>
                        <dd>{{ $log->causer_name ?? 'System' }}@if ($log->causer_email)<div class="muted small">{{ $log->causer_email }}</div>@endif</dd>
                        <dt>When</dt>
                        <dd>{{ local_datetime($log->created_at) }}<div class="muted small">{{ $log->created_at->format('Y-m-d H:i:s.u') }} UTC</div></dd>
                        <dt>Record</dt>
                        <dd>{{ $log->subject_name ?? '—' }}@if ($log->subject_label)<div class="muted small">{{ $log->subject_label }}</div>@endif</dd>
                        <dt>Record ID</dt><dd class="mono">{{ $log->subject_id ?? '—' }}</dd>
                        <dt>IP address</dt><dd class="mono">{{ $log->ip_address ?? '—' }}</dd>
                        <dt>Channel</dt><dd>{{ ucfirst($log->channel) }}</dd>
                        @php $m = is_array($log->meta) ? $log->meta : []; @endphp
                        <dt>Source</dt><dd>{{ \App\Services\Audit\AuditContext::SOURCES[$m['source'] ?? ''] ?? (isset($m['source']) ? ucfirst($m['source']) : '—') }}</dd>
                        <dt>Branch scope</dt><dd>{{ ! empty($m['branch_id']) ? (\App\Models\Branch::find($m['branch_id'])?->name ?? $m['branch_id']) : 'All / not branch-specific' }}</dd>
                        <dt>Evidence</dt><dd>@if (! empty($m['evidence_file_id']))<span class="mono">{{ $m['evidence_file_id'] }}</span>@if ($ev = \App\Models\EvidenceFile::find($m['evidence_file_id']))<div class="muted small">{{ $ev->original_name ?? $ev->name ?? '' }} · SHA-256 {{ \Illuminate\Support\Str::limit((string) ($ev->sha256 ?? ''), 16, '…') }}</div>@endif @else — @endif</dd>
                        @if (! empty($m['break_glass']))<dt>Break-glass</dt><dd><span class="badge badge-danger">Emergency access</span> <span class="mono small">{{ $m['break_glass'] }}</span></dd>@endif
                        <dt>Request</dt><dd class="mono break-all">{{ $log->method }} {{ $log->url ?? '—' }}</dd>
                        <dt>Route</dt><dd class="mono">{{ $log->route ?? '—' }}</dd>
                        <dt>Request ID</dt><dd class="mono break-all">{{ $log->request_id ?? '—' }}</dd>
                        <dt>Device</dt><dd class="small break-all">{{ $log->user_agent ?? '—' }}</dd>
                    </dl>
                </div>
            </div>

            <div class="card">
                <div class="card-header"><h2 class="card-title">Integrity</h2></div>
                <div class="card-body">
                    <dl class="kv">
                        <dt>Sequence</dt><dd>#{{ number_format($log->seq) }}</dd>
                        <dt>Hash</dt><dd class="mono break-all">{{ $log->hash }}</dd>
                        <dt>Previous</dt><dd class="mono break-all">{{ $log->prev_hash }}</dd>
                    </dl>
                    <p class="hint mt-2">Run <code>php artisan audit:verify</code> on the server to check the whole chain.</p>
                </div>
            </div>
        </div>
    </div>
@endsection
