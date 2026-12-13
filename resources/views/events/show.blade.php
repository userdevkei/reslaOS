@extends('layouts.app')
@section('title', 'Event ' . $event->event)

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('events.index') }}" class="back-link"><x-icon name="arrow-left"/> Event queue</a>
            <h1><span class="mono">{{ $event->event }}</span> {!! $event->statusBadge() !!}</h1>
            <p>{{ $event->payload['label'] ?? '' }} · raised {{ local_datetime($event->created_at) }} · attempts {{ $event->attempts }}</p>
        </div>
        @can('events.manage')
            @if (in_array($event->status, ['failed', 'dead'], true))
                <form method="POST" action="{{ route('events.retry', $event) }}">@csrf<button type="submit" class="btn btn-primary"><x-icon name="repeat"/> Retry</button></form>
            @endif
        @endcan
    </div>

    <div class="product-layout">
        <div class="stack">
            <div class="card">
                <div class="card-header"><h2 class="card-title">Handlers</h2></div>
                <div class="dt-wrap">
                    <table class="table table-striped table-sm fs-sm" data-datatable data-paging="false" data-searching="false">
                        <thead><tr><th>Handler</th><th>Status</th><th data-class="text-end">Attempts</th><th>Last error</th></tr></thead>
                        <tbody>
                        @foreach ($handlers as $h)
                            @php $d = $event->deliveries->firstWhere('handler', $h); @endphp
                            <tr>
                                <td class="mono small">{{ $h }}</td>
                                <td>@if (! $d)<span class="badge">Not run yet</span>@elseif ($d->status === 'done')<span class="badge badge-success">Delivered</span>@else<span class="badge badge-danger">Failed</span>@endif</td>
                                <td class="text-end">{{ $d?->attempts ?? 0 }}</td>
                                <td class="small text-danger">{{ $d?->last_error }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            @if ($event->last_error)
                <div class="card"><div class="card-header"><h2 class="card-title">Last error</h2></div><pre class="code-block">{{ $event->last_error }}</pre></div>
            @endif
            <div class="card">
                <div class="card-header"><h2 class="card-title">Payload</h2></div>
                <pre class="code-block">{{ json_encode($event->payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
            </div>
        </div>
        <aside class="stack">
            <div class="card"><div class="card-body">
                <dl class="kv">
                    <dt>ID</dt><dd class="mono">{{ $event->id }}</dd>
                    <dt>Subject</dt><dd>{{ $event->aggregate_type ? class_basename($event->aggregate_type) : '—' }}<div class="mono small">{{ $event->aggregate_id }}</div></dd>
                    <dt>Next attempt</dt><dd>{{ in_array($event->status, ['pending', 'failed'], true) ? local_datetime($event->available_at) : '—' }}</dd>
                    <dt>Delivered</dt><dd>{{ $event->processed_at ? local_datetime($event->processed_at) : '—' }}</dd>
                </dl>
            </div></div>
        </aside>
    </div>
@endsection
