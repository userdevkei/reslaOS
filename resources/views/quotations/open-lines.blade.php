@extends('layouts.app')
@section('title', 'Open quotation lines')
@php use App\Services\Stock\Qty; use App\Models\QuotationLine; @endphp

@section('content')
    <div class="page-header">
        <div>
            <h1>Open quotation lines</h1>
            <p>Every line a customer has not yet decided on (pending or deferred), soonest to expire first. Follow up before the line's validity ends; after that it must be re-quoted.</p>
        </div>
        <div class="header-actions"><a href="{{ route('quotations.index') }}" class="btn btn-sm"><x-icon name="arrow-left"/> Quotations</a></div>
    </div>

    <div class="card">
        <div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable>
            <thead><tr><th>#</th><th>Quotation</th><th>Customer</th><th>Line</th><th>Product</th><th class="text-end">Qty</th><th class="text-end">Gross (KES)</th><th>Status</th><th>Valid until</th><th>Days left</th><th>Owner</th></tr></thead>
            <tbody>
            @foreach ($lines as $i => $l)
                @php $vu = $l->validUntil(); $left = (int) today()->diffInDays($vu, false); @endphp
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td><a href="{{ route('quotations.show', $l->quotation) }}">{{ $l->quotation->reference() }}</a></td>
                    <td>{{ $l->quotation->customer?->name }}</td>
                    <td>{{ $l->line_no }}</td>
                    <td>{{ $l->product?->sku }} <span class="muted">{{ $l->product?->name }}</span></td>
                    <td class="text-end">{{ Qty::show($l->quantity) }}</td>
                    <td class="text-end" data-order="{{ (float) $l->gross_total }}">{{ number_format((float) $l->gross_total, 2) }}</td>
                    <td><span class="badge">{{ QuotationLine::STATUSES[$l->status][0] ?? $l->status }}</span></td>
                    <td data-order="{{ $vu->toDateString() }}">{{ $vu->format('d M Y') }}</td>
                    <td data-order="{{ $left }}"><span class="badge {{ $left < 0 ? 'badge-danger' : ($left <= 2 ? 'badge-warning' : '') }}">{{ $left < 0 ? 'Expired' : $left . 'd' }}</span></td>
                    <td>{{ $l->quotation->creator?->name }}</td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
    </div>
@endsection
