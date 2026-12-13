@extends('layouts.app')
@section('title', 'Event queue')

@section('content')
    <div class="page-header">
        <div>
            <h1>Event queue</h1>
            <p>Business events written with each change and delivered by the worker (<span class="mono">outbox:work</span>, every minute). Failures retry with back-off; after {{ config('events.max_attempts') }} attempts an event becomes a dead letter.</p>
        </div>
        <div class="header-actions">
            @foreach (\App\Models\OutboxEvent::STATUSES as $k => [$label, $tone])
                @if ($counts[$k] ?? 0)<span class="badge{{ $tone ? ' badge-' . $tone : '' }}">{{ $counts[$k] }} {{ strtolower($label) }}</span>@endif
            @endforeach
            @can('events.manage')
                @if ($counts['dead'] ?? 0)
                    <form method="POST" action="{{ route('events.retry-dead') }}" data-confirm="Queue all dead-letter events for another attempt?" data-confirm-button="Retry all">@csrf<button type="submit" class="btn btn-secondary">Retry all dead letters</button></form>
                @endif
            @endcan
        </div>
    </div>
    <div class="card">
        <form id="ev-filters" class="filters-inline" data-auto-submit>
            <div class="form-group">
                <label class="label" for="flt_status">Status</label>
                <select id="flt_status" name="status">
                    <option value="">All</option>
                    @foreach (\App\Models\OutboxEvent::STATUSES as $k => [$label])<option value="{{ $k }}" @selected(request('status') === $k)>{{ $label }}</option>@endforeach
                </select>
            </div>
            <div class="form-group">
                <label class="label" for="flt_event">Event starts with</label>
                <input id="flt_event" name="event" class="input" placeholder="purchase_order.">
            </div>
        </form>
        <div class="dt-wrap">
            <table class="table table-striped table-sm fs-sm" data-datatable data-ajax="{{ route('events.data') }}" data-filter-form="#ev-filters">
                <thead>
                    <tr>
                        <th data-data="event">Event</th>
                        <th data-data="subject" data-orderable="false">Subject</th>
                        <th data-data="created">Raised</th>
                        <th data-data="attempts" data-class="text-end">Attempts</th>
                        <th data-data="status">Status</th>
                        <th data-data="actions" data-orderable="false" data-searchable="false" data-class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
@endsection
