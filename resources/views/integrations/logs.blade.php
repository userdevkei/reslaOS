@extends('layouts.app')
@section('title', 'Integration logs')

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('integrations.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to integrations</a>
            <h1>Integration logs</h1>
            <p>Every provider call and API request: timing, status and redacted payloads. Kept {{ config('integrations.log_retention_days') }} days.</p>
        </div>
        <a href="{{ route('integrations.webhooks') }}" class="btn btn-secondary"><x-icon name="link"/> Webhook events</a>
    </div>

    <div class="card">
        <form id="log-filters" class="filters-inline" data-auto-submit>
            <div class="form-group">
                <label class="label" for="integration">Integration</label>
                <select id="integration" name="integration">
                    <option value="">All</option>
                    @foreach ($connectors as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                </select>
            </div>
            <div class="form-group">
                <label class="label" for="status">Status</label>
                <select id="status" name="status"><option value="">All</option><option value="success">Success</option><option value="failed">Failed</option></select>
            </div>
            <div class="form-group">
                <label class="label" for="direction">Direction</label>
                <select id="direction" name="direction"><option value="">All</option><option value="outbound">Outbound (we call provider)</option><option value="inbound">Inbound (webhooks / API)</option></select>
            </div>
        </form>
        <div class="dt-wrap">
            <table class="table table-striped table-sm fs-sm" data-datatable data-ajax="{{ route('integrations.logs.data') }}" data-filter-form="#log-filters" data-order='[[0,"desc"]]'>
                <thead>
                    <tr>
                        <th data-data="when">When</th>
                        <th data-data="integration">Integration</th>
                        <th data-data="operation">Operation</th>
                        <th data-data="status">Status</th>
                        <th data-data="http">HTTP</th>
                        <th data-data="duration">Time</th>
                        <th data-data="error" data-orderable="false" data-class="cell-wrap">Error</th>
                        <th data-data="actions" data-orderable="false" data-searchable="false" data-class="text-end"></th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
@endsection
