@extends('layouts.portal')
@section('title', $req->number)

@section('content')
    <div class="page-header">
        <div><h1>Request {{ $req->number }}</h1><p>Sent {{ local_datetime($req->created_at) }} · {!! $req->statusBadge() !!}</p></div>
        <div class="header-actions">
            <a href="{{ route('portal.requests.index') }}" class="btn btn-secondary btn-sm"><x-icon name="arrow-left"/> Back</a>
            @if ($req->status === 'submitted')
                <form method="POST" action="{{ route('portal.requests.cancel', $req->id) }}" data-confirm="Cancel request {{ $req->number }}?" data-confirm-button="Cancel request">@csrf<button class="btn btn-ghost-danger btn-sm">Cancel request</button></form>
            @endif
        </div>
    </div>

    @if ($quoteVisible)
        <div class="notice mb-3"><x-icon name="check"/><span>Your quotation is ready: <a href="{{ route('portal.quotes.show', $req->quotation_id) }}" class="strong">{{ $req->quotation->reference() }}</a> — open it to accept the lines you want.</span></div>
    @elseif ($req->status === 'quoted' || $req->status === 'in_review')
        <div class="notice mb-3"><x-icon name="clock"/><span>We're preparing your quotation. You'll be notified when it's ready.</span></div>
    @elseif ($req->status === 'closed')
        <div class="notice mb-3"><x-icon name="alert"/><span>Closed{{ $req->close_reason ? ': ' . $req->close_reason : '' }}.</span></div>
    @endif

    <div class="grid grid-2">
        <div class="card">
            <div class="card-header"><h2 class="card-title">Items requested</h2></div>
            <div class="dt-wrap"><table class="table table-sm fs-sm">
                <thead><tr><th>#</th><th>Part number</th><th>Description</th><th class="text-end">Qty</th></tr></thead>
                <tbody>@foreach ($req->lines as $l)
                    <tr><td>{{ $l->line_no }}</td><td class="mono">{{ $l->part_number ?: '—' }}</td><td class="cell-wrap">{{ $l->description }}</td><td class="text-end">{{ rtrim(rtrim(number_format((float) $l->quantity, 2), '0'), '.') }}</td></tr>
                @endforeach</tbody>
            </table></div>
        </div>
        <div class="card"><div class="card-body">
            <dl class="kv">
                <dt>Vehicle</dt><dd>{{ $req->vehicleLabel() ?? '—' }}</dd>
                <dt>Needed by</dt><dd>{{ $req->needed_by ?: '—' }}</dd>
                <dt>Notes</dt><dd>{{ $req->notes ?: '—' }}</dd>
            </dl>
        </div></div>
    </div>
@endsection
