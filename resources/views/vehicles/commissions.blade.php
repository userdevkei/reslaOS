@extends('layouts.app')
@section('title', 'Agent commissions')

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('vehicles.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to vehicle sales</a>
            <h1>Agent commissions</h1>
            <p>Raised automatically at handover. Approved by someone other than the agent (within their limit), then marked paid with the payment reference.</p>
        </div>
    </div>
    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif
    <div class="card"><div class="dt-wrap">
        <table class="table table-striped table-sm fs-sm" data-datatable data-order='[]'>
            <thead><tr><th>Deal</th><th>Agent</th><th>Customer</th><th>Basis</th><th data-class="text-end">Sale (KES)</th><th data-class="text-end">Commission (KES)</th><th>Status</th><th data-orderable="false" data-class="text-end"></th></tr></thead>
            <tbody>
            @foreach ($commissions as $c)
                <tr>
                    <td><a href="{{ route('vehicles.show', $c->vehicle_deal_id) }}" class="sku-link">{{ $c->deal?->number }}</a><div class="muted small">{{ $c->deal?->handed_over_at?->format('d M Y') }}</div></td>
                    <td>{{ $c->agent?->name }}</td><td>{{ $c->deal?->customer?->name }}</td><td class="small">{{ $c->basis }}</td>
                    <td>{{ number_format((float) $c->base_amount, 0) }}</td><td class="strong">{{ number_format((float) $c->amount, 2) }}</td>
                    <td>{!! $c->statusBadge() !!}@if ($c->approver)<div class="muted small">{{ $c->approver->name }}</div>@endif @if ($c->paid_reference)<div class="muted small">{{ $c->paid_reference }}</div>@endif</td>
                    <td>@can('vehicles.commission_approve')<div class="actions">
                        @if ($c->status === 'pending')
                            <form method="POST" action="{{ route('vehicles.commissions.approve', $c) }}" data-confirm="Approve KES {{ number_format((float) $c->amount, 2) }} for {{ $c->agent?->name }}?" data-confirm-button="Approve" data-confirm-tone="primary">@csrf<button type="submit" class="btn btn-primary btn-sm">Approve</button></form>
                        @elseif ($c->status === 'approved')
                            <details class="inline-pop"><summary class="btn btn-secondary btn-sm">Mark paid</summary>
                                <form method="POST" action="{{ route('vehicles.commissions.pay', $c) }}" class="inline-pop-body">@csrf<input type="text" name="reference" class="input" required maxlength="120" placeholder="M-Pesa / bank ref." aria-label="Reference"><button type="submit" class="btn btn-primary btn-sm">Save</button></form></details>
                        @endif
                    </div>@endcan</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div></div>
@endsection
