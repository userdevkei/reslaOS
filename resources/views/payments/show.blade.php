@extends('layouts.app')
@section('title', $p->number)
@section('content')
    <div class="page-header">
        <div><a href="{{ route('payments.index') }}" class="back-link"><x-icon name="arrow-left"/> Receipts</a>
            <h1>Receipt <span class="mono">{{ $p->number }}</span> {!! $p->statusBadge() !!}</h1>
            <p><a href="{{ route('customers.show', $p->customer) }}">{{ $p->customer->name }}</a> · KES {{ number_format((float) $p->amount, 2) }} · {{ $p->methodLabel() }} {{ $p->reference }} · {{ $p->received_on->format('d M Y') }} · by {{ $p->receiver?->name ?? 'System (auto-matched)' }}</p></div>
        <div class="header-actions"><a href="{{ route('payments.pdf', $p) }}" target="_blank" class="btn btn-secondary btn-sm"><x-icon name="file-text"/> Receipt PDF</a></div>
    </div>
    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif
    @if (session('open_pdf'))<div class="notice"><x-icon name="file-text"/><span><a href="{{ session('open_pdf') }}" target="_blank" class="strong">Print the receipt</a></span></div>@endif
    @if ($p->status === 'reversed')<div class="alert alert-error"><x-icon name="alert"/><span>Reversed by {{ $p->reverser?->name }} {{ local_datetime($p->reversed_at) }}: {{ $p->reversal_reason }}</span></div>@endif
    <div class="product-layout">
        <div class="stack">
            <div class="card"><div class="card-header"><h2 class="card-title">Allocations</h2></div><div class="dt-wrap"><table class="table table-striped table-sm fs-sm">
                <thead><tr><th>Invoice</th><th class="text-end">Amount</th><th>When</th><th>By</th><th></th></tr></thead>
                <tbody>@forelse ($allocs as $a)<tr class="{{ $a->status === 'reversed' ? 'row-muted' : '' }}"><td><a href="{{ route('invoices.show', $a->invoice) }}">{{ $a->invoice->number }}</a></td>
                    <td class="text-end">{{ number_format((float) $a->amount, 2) }}{{ $a->status === 'reversed' ? ' (removed)' : '' }}</td><td class="small">{{ local_datetime($a->created_at) }}</td><td class="small">{{ $a->creator?->name ?? 'System' }}</td>
                    <td class="text-end">@if ($a->status === 'active')@can('payments.reverse')<form method="POST" action="{{ route('payments.unallocate', $a) }}">@csrf @method('DELETE')<button class="btn btn-ghost btn-sm">Unallocate</button></form>@endcan @endif</td></tr>
                @empty<tr><td colspan="5" class="muted small">Not allocated.</td></tr>@endforelse</tbody></table></div>
                @if ($p->status === 'posted' && (float) $p->unallocated > 0 && $open->isNotEmpty())@can('payments.receive')
                    <form method="POST" action="{{ route('payments.allocate', $p) }}" class="card-body stack-sm">@csrf
                        <div class="small strong">Allocate KES {{ number_format((float) $p->unallocated, 2) }} on account</div>
                        @foreach ($open as $i)<div class="inline-form"><span class="small" style="min-width:220px">{{ $i->number }} · balance {{ number_format((float) $i->balance, 2) }}</span>
                            <input type="number" step="any" min="0" max="{{ (float) $i->balance }}" name="alloc[{{ $i->id }}]" class="input" style="max-width:140px" aria-label="Amount"></div>@endforeach
                        <div class="inline-form"><button class="btn btn-primary btn-sm">Allocate</button><button class="btn btn-secondary btn-sm" name="auto" value="1">Oldest first</button></div></form>
                @endcan @endif
            </div>
        </div>
        <aside class="stack">
            <div class="card"><div class="card-body"><dl class="kv"><dt>Amount</dt><dd>{{ number_format((float) $p->amount, 2) }}</dd><dt>Allocated</dt><dd>{{ number_format((float) $p->allocated, 2) }}</dd>
                <dt>On account</dt><dd class="strong">{{ number_format((float) $p->unallocated, 2) }}</dd>
                @if ($p->mpesa)<dt>M-Pesa</dt><dd>{{ $p->mpesa->mpesa_receipt }} · {{ $p->mpesa->payer_name }}</dd>@endif
                @if ($p->notes)<dt>Notes</dt><dd>{{ $p->notes }}</dd>@endif</dl></div></div>
            @if ($p->status === 'posted')@can('payments.reverse')
                <details class="card"><summary class="card-header"><h2 class="card-title">Reverse receipt</h2></summary>
                    <form method="POST" action="{{ route('payments.reverse', $p) }}" class="card-body stack-sm">@csrf<div class="small muted">Bounced cheque, wrong customer, duplicate. Someone other than the cashier who took it.</div>
                        <input type="text" name="reason" class="input" placeholder="Reason" required maxlength="255" aria-label="Reason"><button class="btn btn-danger btn-sm">Reverse</button></form></details>
            @endcan @endif
        </aside>
    </div>
@endsection
