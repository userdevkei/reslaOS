@extends('layouts.app')
@section('title', 'Webhook events')

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('integrations.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to integrations</a>
            <h1>Webhook events</h1>
            <p>Callbacks received from providers. Duplicates are acknowledged but applied once. Failed events can be re-queued.</p>
        </div>
        <a href="{{ route('integrations.logs') }}" class="btn btn-secondary"><x-icon name="activity"/> Integration logs</a>
    </div>

    <div class="card">
        <form id="webhook-filters" class="filters-inline" data-auto-submit>
            <div class="form-group">
                <label class="label" for="integration">Integration</label>
                <select id="integration" name="integration">
                    <option value="">All</option>
                    @foreach ($connectors as $key => $label)@continue($key === 'api')<option value="{{ $key }}">{{ $label }}</option>@endforeach
                </select>
            </div>
            <div class="form-group">
                <label class="label" for="status">Status</label>
                <select id="status" name="status">
                    <option value="">All</option>
                    <option value="received">Received (queued)</option>
                    <option value="processed">Processed</option>
                    <option value="stored">Stored (for later modules)</option>
                    <option value="failed">Failed</option>
                </select>
            </div>
        </form>
        <div class="dt-wrap">
            <table class="table table-striped table-sm fs-sm" data-datatable data-ajax="{{ route('integrations.webhooks.data') }}" data-filter-form="#webhook-filters" data-order='[[0,"desc"]]'>
                <thead>
                    <tr>
                        <th data-data="when">Received</th>
                        <th data-data="integration">Integration</th>
                        <th data-data="event">Event</th>
                        <th data-data="status">Status</th>
                        <th data-data="attempts">Attempts</th>
                        <th data-data="actions" data-orderable="false" data-searchable="false" data-class="text-end"></th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
@endsection
