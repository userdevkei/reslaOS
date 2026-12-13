@extends('layouts.app')
@section('title', $req->number)

@section('content')
    <div class="page-header">
        <div><h1>Portal request {{ $req->number }}</h1><p>{{ local_datetime($req->created_at) }} · {!! $req->statusBadge() !!}</p></div>
        <div class="header-actions">
            <a href="{{ route('portal-requests.index') }}" class="btn btn-secondary btn-sm"><x-icon name="arrow-left"/> Back</a>
            @if ($req->isOpen())
                @can('quotations.create')
                    <details class="inline-pop"><summary class="btn btn-ghost-danger btn-sm">Close without quote</summary>
                        <form method="POST" action="{{ route('portal-requests.close', $req) }}" class="inline-pop-body">@csrf
                            <input name="reason" class="input" maxlength="255" placeholder="Reason (sent to the customer)" required aria-label="Reason">
                            <button class="btn btn-danger btn-sm">Close</button></form></details>
                    <form method="POST" action="{{ route('portal-requests.quote', $req) }}" data-loading>@csrf<button class="btn btn-primary btn-sm" data-loading-text="Starting…"><x-icon name="file-text"/> Start quotation</button></form>
                @endcan
            @elseif ($req->quotation)
                <a href="{{ route('quotations.show', $req->quotation) }}" class="btn btn-primary btn-sm"><x-icon name="file-text"/> {{ $req->quotation->reference() }}</a>
            @endif
        </div>
    </div>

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
        <div class="stack">
            <div class="card"><div class="card-body">
                <dl class="kv">
                    <dt>Customer</dt><dd>@if ($req->customer)<a href="{{ route('customers.show', $req->customer) }}">{{ $req->customer->name }}</a> · {{ $req->customer->code }}@endif</dd>
                    <dt>Requested by</dt><dd>{{ $req->user?->name }}<div class="small muted">{{ $req->user?->email }}{{ $req->user?->phone ? ' · ' . $req->user->phone : '' }}</div></dd>
                    <dt>Vehicle</dt><dd>{{ $req->vehicleLabel() ?? '—' }}</dd>
                    <dt>Needed by</dt><dd>{{ $req->needed_by ?: '—' }}</dd>
                    <dt>Notes</dt><dd>{{ $req->notes ?: '—' }}</dd>
                    <dt>Branch</dt><dd>{{ $req->branch?->name ?? '—' }}</dd>
                    @if ($req->handler)<dt>Handled by</dt><dd>{{ $req->handler->name }}</dd>@endif
                    @if ($req->close_reason)<dt>Closed</dt><dd>{{ $req->close_reason }}</dd>@endif
                </dl>
            </div></div>
            <p class="hint">"Start quotation" creates a draft for this customer with the request in its internal notes. Add the products and prices there, then send it: the customer sees it under Quotations in the portal and can accept lines online.</p>
        </div>
    </div>
@endsection
