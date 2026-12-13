@extends('layouts.portal')
@section('title', 'Invoices')

@section('content')
    <div class="page-header">
        <div><h1>Invoices</h1><p>Tax invoices and credit notes. Each PDF carries the KRA eTIMS details once signed.</p></div>
        <div class="header-actions"><a href="{{ route('portal.statement') }}" class="btn btn-secondary btn-sm"><x-icon name="landmark"/> Statement</a></div>
    </div>
    <div class="card">
        @if ($invoices->isEmpty())
            <div class="empty">No invoices yet.</div>
        @else
            <div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable data-order='[[1,"desc"]]'>
                <thead><tr><th>Number</th><th>Date</th><th>Due</th><th>Status</th><th data-class="text-end">Total</th><th data-class="text-end">Balance</th><th data-orderable="false"></th></tr></thead>
                <tbody>@foreach ($invoices as $inv)
                    <tr>
                        <td class="strong">{{ $inv->number }}@if ($inv->isCredit())<div class="small muted">Credit note</div>@endif</td>
                        <td data-order="{{ $inv->invoice_date?->format('Ymd') }}">{{ $inv->invoice_date?->format('d/m/Y') }}</td>
                        <td data-order="{{ $inv->due_date?->format('Ymd') }}">{{ $inv->due_date?->format('d/m/Y') ?? '—' }}@if ($inv->daysOverdue())<div class="small text-danger">{{ $inv->daysOverdue() }} days overdue</div>@endif</td>
                        <td>{!! $inv->statusBadge() !!}</td>
                        <td class="text-end">{{ format_money($inv->total) }}</td>
                        <td class="text-end">{{ $inv->isCredit() ? '—' : format_money($inv->balance) }}</td>
                        <td class="text-end"><a href="{{ route('portal.invoices.pdf', $inv->id) }}" target="_blank" class="btn btn-secondary btn-sm"><x-icon name="download"/> PDF</a></td>
                    </tr>
                @endforeach</tbody>
            </table></div>
        @endif
    </div>
@endsection
