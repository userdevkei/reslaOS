@extends('layouts.portal')
@section('title', 'Quotations')

@section('content')
    <div class="page-header"><div><h1>Quotations</h1><p>Quotations we've sent you. Open one to accept the lines you want — we then confirm your order.</p></div></div>
    <div class="card">
        @if ($quotes->isEmpty())
            <div class="empty">No quotations yet.</div>
        @else
            <div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable data-order='[[2,"desc"]]'>
                <thead><tr><th>Quotation</th><th>Vehicle</th><th>Date</th><th>Valid until</th><th>Status</th><th data-class="text-end">Total</th><th data-orderable="false"></th></tr></thead>
                <tbody>@foreach ($quotes as $q)
                    <tr>
                        <td class="strong">{{ $q->reference() }}@if ($q->customer_reference)<div class="muted small">Your ref {{ $q->customer_reference }}</div>@endif</td>
                        <td>{{ $q->vehicle?->label() ?? '—' }}</td>
                        <td data-order="{{ $q->quote_date->format('Ymd') }}">{{ $q->quote_date->format('d/m/Y') }}</td>
                        <td data-order="{{ $q->valid_until->format('Ymd') }}">{{ $q->valid_until->format('d/m/Y') }}</td>
                        <td>{!! $q->isOpenForAcceptance() ? '<span class="badge badge-warning">Awaiting your reply</span>' : $q->statusBadge() !!}</td>
                        <td class="text-end">{{ format_money($q->total) }}</td>
                        <td class="text-end nowrap"><a href="{{ route('portal.quotes.show', $q->id) }}" class="btn btn-{{ $q->isOpenForAcceptance() ? 'primary' : 'secondary' }} btn-sm">{{ $q->isOpenForAcceptance() ? 'Review' : 'Open' }}</a>
                            <a href="{{ route('portal.quotes.pdf', $q->id) }}" target="_blank" class="btn btn-secondary btn-sm"><x-icon name="download"/></a></td>
                    </tr>
                @endforeach</tbody>
            </table></div>
        @endif
    </div>
@endsection
