@extends('layouts.app')
@section('title', 'Partner network')

@section('content')
    <div class="page-header">
        <div>
            <h1>Partner network</h1>
            <p>Approved dealers, traders and workshops we source from when our branches cannot serve a customer. RFQs collect offers; awarding one raises an LPO to the partner for normal approval.</p>
        </div>
        <div class="header-actions">
            @can('partners.manage')
                <a href="{{ route('partners.rfqs.create') }}" class="btn btn-secondary btn-sm"><x-icon name="search"/> New RFQ</a>
                <a href="{{ route('partners.create') }}" class="btn btn-primary btn-sm"><x-icon name="plus"/> New partner</a>
            @endcan
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h2 class="card-title">RFQs</h2></div>
        <div class="dt-wrap">
            <table class="table table-striped table-sm fs-sm" data-datatable data-order='[]'>
                <thead><tr><th>RFQ</th><th>Item</th><th data-class="text-end">Qty</th><th>Needed by</th><th data-class="text-end">Offers</th><th>Status</th><th data-orderable="false" data-class="text-end"></th></tr></thead>
                <tbody>
                @foreach ($rfqs as $r)
                    <tr>
                        <td class="mono">{{ $r->number }}<div class="muted small">{{ $r->created_at->format('d M Y') }}</div></td>
                        <td>{{ $r->product?->sku ? $r->product->sku . ' — ' : '' }}{{ $r->description }}@if ($r->part_number)<div class="muted small mono">{{ $r->part_number }}</div>@endif</td>
                        <td>{{ \App\Services\Stock\Qty::show($r->quantity) }}</td>
                        <td>{{ $r->needed_by?->format('d M Y') ?? '—' }}</td>
                        <td>{{ $r->offers_count }} / {{ count($r->invited ?? []) }}</td>
                        <td><span class="badge {{ $r->status === 'open' ? 'badge-warning' : ($r->status === 'awarded' ? 'badge-success' : '') }}">{{ ucfirst($r->status) }}</span></td>
                        <td><div class="actions"><a href="{{ route('partners.rfqs.show', $r) }}" class="btn btn-secondary btn-sm">Open</a></div></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h2 class="card-title">Partners</h2></div>
        <div class="dt-wrap">
            <table class="table table-striped table-sm fs-sm" data-datatable>
                <thead><tr><th>Partner</th><th>Type</th><th>Capabilities</th><th>Regions</th><th data-class="text-end">Offers / won</th><th>Supplier record</th><th>Agreement</th><th>Status</th></tr></thead>
                <tbody>
                @foreach ($partners as $p)
                    <tr>
                        <td><a href="{{ route('partners.show', $p) }}" class="strong">{{ $p->party->display_name }}</a><div class="muted small mono">{{ $p->code }}</div></td>
                        <td>{{ config("crm.partners.types.{$p->type}") }}</td>
                        <td class="small">{{ collect($p->capabilities ?? [])->map(fn ($c) => config("crm.partners.capabilities.{$c}"))->implode(', ') }}</td>
                        <td class="small">{{ $p->regions }}</td>
                        <td>{{ $p->offers_count }} / {{ $p->won_count }}</td>
                        <td>{!! $p->supplier ? e($p->supplier->code) . ' ' . $p->supplier->statusBadge() : '<span class="muted">None</span>' !!}</td>
                        <td class="small {{ $p->agreement_end?->isPast() ? 'text-danger' : '' }}">{{ $p->agreement_end ? 'to ' . $p->agreement_end->format('d M Y') : '—' }}</td>
                        <td>{!! $p->statusBadge() !!}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection
