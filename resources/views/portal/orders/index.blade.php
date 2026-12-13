@extends('layouts.portal')
@section('title', 'Orders')

@section('content')
    <div class="page-header"><div><h1>Orders</h1><p>Your orders and how far each one is: confirmation, picking and delivery.</p></div></div>
    <div class="card">
        @if ($orders->isEmpty())
            <div class="empty">No orders yet.</div>
        @else
            <div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable data-order='[[1,"desc"]]'>
                <thead><tr><th>Order</th><th>Date</th><th>Your ref</th><th>Status</th><th>Delivery</th><th data-class="text-end">Total</th><th data-orderable="false"></th></tr></thead>
                <tbody>@foreach ($orders as $o)
                    <tr>
                        <td class="strong">{{ $o->number }}</td>
                        <td data-order="{{ $o->order_date?->format('Ymd') }}">{{ $o->order_date?->format('d/m/Y') }}</td>
                        <td>{{ $o->customer_reference ?: '—' }}</td>
                        <td>{!! $o->status === 'draft' ? '<span class="badge badge-warning">Awaiting our confirmation</span>' : $o->statusBadge() !!}</td>
                        <td>{!! $o->fulfilmentBadge() !!}</td>
                        <td class="text-end">{{ format_money($o->total) }}</td>
                        <td class="text-end"><a href="{{ route('portal.orders.show', $o->id) }}" class="btn btn-secondary btn-sm">Open</a></td>
                    </tr>
                @endforeach</tbody>
            </table></div>
        @endif
    </div>
@endsection
