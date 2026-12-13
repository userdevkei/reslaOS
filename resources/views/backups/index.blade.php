@extends('layouts.app')
@section('title', 'Backups & recovery')

@section('content')
    @php $s = $status; $B = fn ($b) => \App\Models\BackupRun::bytes($b); @endphp
    <div class="page-header">
        <div><h1>Backups & recovery</h1><p>Encrypted daily backups of the database and /files to <span class="mono">{{ $s['path'] }}</span>. RPO {{ $settings['rpo_hours'] }} h · RTO {{ $settings['rto_hours'] }} h.</p></div>
        <div class="header-actions">
            <a href="{{ route('backups.runbook') }}" class="btn btn-secondary btn-sm"><x-icon name="file-text"/> Recovery runbook</a>
            @can('backups.run')
                <form method="POST" action="{{ route('backups.run') }}" class="inline-form">@csrf
                    <select name="scope" class="input input-sm" aria-label="Scope"><option value="full">Database + files</option><option value="database">Database only</option><option value="files">Files only</option></select>
                    <button class="btn btn-primary btn-sm" type="submit"><x-icon name="archive"/> Back up now</button></form>
            @endcan
        </div>
    </div>
    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif
    @if (! $s['key_ok'] && $settings['encrypt'])<div class="alert alert-error"><x-icon name="lock"/><span><span class="strong">BACKUP_KEY is not set.</span> Backups will fail. Run <span class="mono">php artisan backup:key</span>, add the line to .env and keep a copy off this server.</span></div>@endif
    <div class="notice notice-warning"><x-icon name="alert"/><span><span class="strong">Local disk only.</span> A fire, theft, ransomware or disk failure on this server takes the backups with it. Copy {{ $s['path'] }} off-site (S3-compatible bucket or a second server) before go-live.</span></div>

    <div class="stat-row">
        <div class="stat {{ $s['rpo_ok'] ? 'stat-ok' : 'stat-bad' }}"><div class="stat-label">Newest good backup</div><div class="stat-value">{{ $s['last'] ? $s['age_hours'] . ' h ago' : 'None' }}</div><div class="small">{{ $s['last'] ? $s['last']->number . ' · ' . $B($s['last']->size_bytes) : 'Take one now' }}</div></div>
        <div class="stat {{ $s['passed'] && $s['passed']->started_at->gte(now()->subDays($settings['restore_test_days'])) ? 'stat-ok' : 'stat-bad' }}"><div class="stat-label">Last passed restore test</div><div class="stat-value">{{ $s['passed'] ? $s['passed']->started_at->diffForHumans(short: true) : 'Never' }}</div><div class="small">{{ $s['passed'] ? 'Restored in ' . gmdate('H:i:s', (int) $s['passed']->duration_seconds) : 'Required every ' . $settings['restore_test_days'] . ' days' }}</div></div>
        <div class="stat {{ $s['rto_ok'] ? 'stat-ok' : '' }}"><div class="stat-label">Measured restore vs RTO</div><div class="stat-value">{{ $s['passed'] && $s['passed']->duration_seconds !== null ? round($s['passed']->duration_seconds / 60) . ' min' : '—' }}</div><div class="small">Target ≤ {{ $settings['rto_hours'] }} h</div></div>
        <div class="stat"><div class="stat-label">Stored / free</div><div class="stat-value">{{ $B($s['used']) }}</div><div class="small">{{ $s['free'] ? $B($s['free']) . ' free' : '—' }}</div></div>
        <div class="stat {{ $s['open'] ? 'stat-bad' : 'stat-ok' }}"><div class="stat-label">Open incidents</div><div class="stat-value">{{ $s['open'] }}</div><div class="small">{{ $settings['encrypt'] ? 'Encrypted (XChaCha20-Poly1305)' : 'NOT encrypted' }}</div></div>
    </div>

    <div class="product-layout">
        <div class="stack">
            @if ($incidents->isNotEmpty())
                <div class="card"><div class="card-header"><h2 class="card-title">Incidents</h2></div>
                    <div class="dt-wrap"><table class="table table-striped table-sm fs-sm">
                        <thead><tr><th>No.</th><th>Severity</th><th>Incident</th><th>Opened</th><th>Status</th><th></th></tr></thead>
                        <tbody>@foreach ($incidents as $i)
                            <tr class="{{ $i->status === 'open' ? 'row-warn' : 'row-muted' }}"><td class="mono">{{ $i->number }}</td><td>{!! $i->severityBadge() !!}</td>
                                <td class="strong wrap">{{ $i->title }}@if ($i->details)<div class="small muted" style="white-space:pre-line">{{ \Illuminate\Support\Str::limit($i->details, 300) }}</div>@endif
                                    @if ($i->resolution)<div class="small">Resolved: {{ $i->resolution }} {{ $i->resolved_at ? '(' . local_datetime($i->resolved_at) . ')' : '' }}</div>@endif</td>
                                <td class="small">{{ local_datetime($i->created_at) }}</td><td>{{ ucfirst($i->status) }}</td>
                                <td>@if ($i->status === 'open')@can('backups.test')<details class="inline-pop"><summary class="btn btn-ghost btn-sm">Resolve</summary>
                                    <form method="POST" action="{{ route('backups.incidents.resolve', $i) }}" class="inline-pop-body">@csrf<input type="text" name="resolution" class="input" placeholder="What was done" required maxlength="2000" aria-label="Resolution"><button class="btn btn-primary btn-sm">Resolve</button></form></details>@endcan @endif</td></tr>
                        @endforeach</tbody></table></div></div>
            @endif

            <div class="card"><div class="card-header"><h2 class="card-title">Backups</h2><span class="small muted">Retention: {{ $settings['keep_daily'] }} daily · {{ $settings['keep_weekly'] }} weekly · {{ $settings['keep_monthly'] }} monthly. Backups cannot be downloaded from the web.</span></div>
                <div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable data-order='[[1,"desc"]]'>
                    <thead><tr><th>No.</th><th>Started</th><th>Scope</th><th>By</th><th data-class="text-end">Size</th><th data-class="text-end">Took</th><th>Tier</th><th>Status</th><th data-orderable="false"></th></tr></thead>
                    <tbody>@foreach ($runs as $r)
                        <tr class="{{ $r->purged_at ? 'row-muted' : '' }}"><td class="mono">{{ $r->number }}</td><td data-order="{{ $r->started_at->format('YmdHis') }}">{{ local_datetime($r->started_at) }}</td>
                            <td>{{ ucfirst($r->scope) }}</td><td class="small">{{ $r->trigger === 'schedule' ? 'Schedule' : ($r->creator?->name ?? 'Manual') }}</td><td>{{ $B($r->size_bytes) }}</td>
                            <td>{{ $r->duration_seconds !== null ? gmdate('H:i:s', $r->duration_seconds) : '—' }}</td><td>{{ $r->tier ?? '' }}</td>
                            <td class="wrap">{!! $r->statusBadge() !!}@if ($r->error)<div class="small text-danger">{{ \Illuminate\Support\Str::limit($r->error, 140) }}</div>@endif</td>
                            <td class="text-end">@if ($r->isUsable())@can('backups.test')
                                <form method="POST" action="{{ route('backups.verify', $r) }}" class="d-inline">@csrf<button class="btn btn-ghost btn-sm" title="Re-check SHA-256">Verify</button></form>
                                <form method="POST" action="{{ route('backups.test', $r) }}" class="d-inline" data-confirm="Restore {{ $r->number }} into a scratch database to test it? The live database is not touched." data-confirm-button="Run test" data-confirm-tone="primary">@csrf<button class="btn btn-secondary btn-sm">Restore test</button></form>
                            @endcan @endif</td></tr>
                    @endforeach</tbody></table></div></div>

            <div class="card"><div class="card-header"><h2 class="card-title">Restore tests</h2></div>
                <div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable data-order='[[1,"desc"]]'>
                    <thead><tr><th>No.</th><th>When</th><th>Backup</th><th>Method</th><th>Target</th><th data-class="text-end">Duration</th><th>By</th><th>Result</th></tr></thead>
                    <tbody>@foreach ($tests as $t)
                        <tr><td class="mono"><a href="{{ route('backups.tests.show', $t) }}">{{ $t->number }}</a></td><td data-order="{{ $t->started_at->format('YmdHis') }}">{{ local_datetime($t->started_at) }}</td>
                            <td class="mono small">{{ $t->backup?->number ?? '—' }}</td><td>{{ ucfirst($t->method) }}</td><td class="small">{{ $t->target }}</td>
                            <td>{{ $t->duration_seconds !== null ? gmdate('H:i:s', $t->duration_seconds) : '—' }}</td><td class="small">{{ $t->performer?->name ?? 'Schedule' }}</td><td>{!! $t->statusBadge() !!}</td></tr>
                    @endforeach</tbody></table></div>
                @can('backups.test')
                    <details><summary class="card-footer-bar"><span class="btn btn-ghost btn-sm"><x-icon name="plus"/> Record a manual restore test</span></summary>
                        <form method="POST" action="{{ route('backups.tests.store') }}" enctype="multipart/form-data" class="card-body" novalidate>@csrf
                            <div class="form-grid">
                                @include('partials.forms.select', ['name' => 'backup_run_id', 'label' => 'Backup restored', 'options' => $usable->mapWithKeys(fn ($u) => [$u->id => $u->number . ' — ' . local_datetime($u->started_at)]), 'empty' => '— other / off-site copy —'])
                                @include('partials.forms.field', ['name' => 'target', 'label' => 'Restored to', 'required' => true, 'placeholder' => 'e.g. spare server 10.0.0.5, fresh VM'])
                                @include('partials.forms.field', ['name' => 'minutes', 'label' => 'Time to service restored (minutes)', 'type' => 'number', 'required' => true])
                                @include('partials.forms.select', ['name' => 'status', 'label' => 'Result', 'options' => ['passed' => 'Passed — application worked on the restored copy', 'failed' => 'Failed'], 'required' => true])
                                @include('partials.forms.field', ['name' => 'notes', 'label' => 'What was checked', 'type' => 'textarea', 'required' => true, 'full' => true, 'maxlength' => 4000])
                                @include('partials.forms.field', ['name' => 'file', 'label' => 'Evidence (screenshot, log)', 'type' => 'file'])
                            </div><button class="btn btn-primary btn-sm mt-1">Record test</button></form></details>
                @endcan
            </div>
        </div>

        <aside class="stack">
            @can('backups.manage')
                <form method="POST" action="{{ route('backups.settings') }}" class="card" novalidate>@csrf
                    <div class="card-header"><h2 class="card-title">Policy</h2></div>
                    <div class="card-body stack-sm">
                        @include('partials.forms.switch', ['name' => 'enabled', 'label' => 'Daily scheduled backup', 'checked' => $settings['enabled']])
                        @include('partials.forms.field', ['name' => 'daily_at', 'label' => 'Time (server)', 'type' => 'time', 'value' => $settings['daily_at'], 'required' => true])
                        @include('partials.forms.select', ['name' => 'scope', 'label' => 'Scheduled scope', 'options' => ['full' => 'Database + files', 'database' => 'Database only', 'files' => 'Files only'], 'value' => $settings['scope']])
                        @include('partials.forms.switch', ['name' => 'encrypt', 'label' => 'Encrypt backups', 'checked' => $settings['encrypt'], 'hint' => 'Leave on: backups hold payroll and customer data.'])
                        <div class="form-grid">
                            @include('partials.forms.field', ['name' => 'keep_daily', 'label' => 'Keep daily', 'type' => 'number', 'value' => $settings['keep_daily']])
                            @include('partials.forms.field', ['name' => 'keep_weekly', 'label' => 'Keep weekly', 'type' => 'number', 'value' => $settings['keep_weekly']])
                            @include('partials.forms.field', ['name' => 'keep_monthly', 'label' => 'Keep monthly', 'type' => 'number', 'value' => $settings['keep_monthly']])
                            @include('partials.forms.field', ['name' => 'min_free_gb', 'label' => 'Alert below (GB free)', 'type' => 'number', 'value' => $settings['min_free_gb']])
                            @include('partials.forms.field', ['name' => 'rpo_hours', 'label' => 'RPO (hours)', 'type' => 'number', 'value' => $settings['rpo_hours'], 'hint' => 'Max data loss tolerated.'])
                            @include('partials.forms.field', ['name' => 'rto_hours', 'label' => 'RTO (hours)', 'type' => 'number', 'value' => $settings['rto_hours'], 'hint' => 'Max time to restore.'])
                            @include('partials.forms.field', ['name' => 'restore_test_days', 'label' => 'Restore test every (days)', 'type' => 'number', 'value' => $settings['restore_test_days']])
                        </div>
                        @include('partials.forms.field', ['name' => 'runbook', 'label' => 'Site notes for the runbook', 'type' => 'textarea', 'value' => $settings['runbook'], 'maxlength' => 20000, 'hint' => 'Who to call, where the key copy is, server and DNS access, off-site location.'])
                    </div>
                    <div class="card-footer-bar"><button class="btn btn-primary btn-sm">Save policy</button></div></form>
            @endcan
            <div class="card"><div class="card-header"><h2 class="card-title">Schedule</h2></div><div class="card-body small stack-sm">
                <div>Backup daily at {{ $settings['daily_at'] }} · monitor hourly · fingerprints re-checked daily 04:10 · automated restore test Sundays 03:00.</div>
                <div>Alerts (in-app + email) go to holders of backups.manage and backups.test; one per condition until it clears.</div>
            </div></div>
        </aside>
    </div>
@endsection
