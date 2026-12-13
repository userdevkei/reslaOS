@extends('layouts.portal')
@section('title', $quote->reference())

@section('content')
    <div class="page-header">
        <div>
            <h1>Quotation {{ $quote->reference() }}</h1>
            <p>{{ $quote->quote_date->format('d/m/Y') }} · valid until {{ $quote->valid_until->format('d/m/Y') }}@if ($quote->vehicle) · {{ $quote->vehicle->label() }}@endif · {!! $quote->statusBadge() !!}</p>
        </div>
        <div class="header-actions">
            <a href="{{ route('portal.quotes.index') }}" class="btn btn-secondary btn-sm"><x-icon name="arrow-left"/> Back</a>
            <a href="{{ route('portal.quotes.pdf', $quote->id) }}" target="_blank" class="btn btn-secondary btn-sm"><x-icon name="download"/> PDF</a>
        </div>
    </div>

    <form method="POST" action="{{ route('portal.quotes.accept', $quote->id) }}" data-loading novalidate>@csrf
        <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', (string) \Illuminate\Support\Str::uuid()) }}">
        <div class="card mb-3">
            <div class="card-header"><h2 class="card-title">Lines</h2>@if ($canAccept)<span class="muted small">Choose what you want for each line. Alternatives: pick one.</span>@endif</div>
            <div class="dt-wrap"><table class="table table-sm fs-sm">
                <thead><tr><th>#</th><th>Item</th><th class="text-end">Qty</th><th class="text-end">Unit price</th><th class="text-end">Total (excl. VAT)</th><th>Availability</th><th>{{ $canAccept ? 'Your decision' : 'Status' }}</th></tr></thead>
                <tbody>@foreach ($quote->lines as $l)
                    <tr>
                        <td>{{ $l->line_no }}</td>
                        <td class="cell-wrap"><span class="strong">{{ $l->description ?: $l->product?->name }}</span>@if ($l->product)<div class="muted small mono">{{ $l->product->sku }}</div>@endif
                            @if ($l->alternative_of_id)<div class="small text-warning">Alternative to line {{ optional($quote->lines->firstWhere('id', $l->alternative_of_id))->line_no }}</div>@endif</td>
                        <td class="text-end">{{ rtrim(rtrim(number_format((float) $l->quantity, 2), '0'), '.') }}</td>
                        <td class="text-end">{{ format_money($l->net_price) }}</td>
                        <td class="text-end">{{ format_money($l->line_total) }}</td>
                        <td class="small">{{ $l->lead_time ?: '—' }}</td>
                        <td>
                            @if ($canAccept && $l->isOpen() && $l->isExpired())
                                <span class="badge badge-danger">Expired {{ $l->validUntil()->format('d M') }}</span><div class="muted small">Ask us to re-quote</div>
                            @elseif ($canAccept && $l->isOpen())
                                <div class="small muted">Valid to {{ $l->validUntil()->format('d M Y') }}</div>
                                <input type="number" name="quantities[{{ $l->id }}]" class="input input-sm text-end mb-1" style="max-width:6rem" step="any" min="0" max="{{ (float) $l->quantity }}"
                                       value="{{ old("quantities.{$l->id}", (float) $l->quantity) }}" aria-label="Quantity you want on line {{ $l->line_no }}" title="You can take fewer than quoted">
                                @error("quantities.{$l->id}")<span class="error">{{ $message }}</span>@enderror
                                <select name="decisions[{{ $l->id }}]" class="input input-sm" aria-label="Decision for line {{ $l->line_no }}">
                                    <option value="pending">Decide later</option>
                                    <option value="accepted" @selected(old("decisions.{$l->id}") === 'accepted')>Accept</option>
                                    <option value="deferred" @selected(old("decisions.{$l->id}") === 'deferred')>Not now</option>
                                    <option value="rejected" @selected(old("decisions.{$l->id}") === 'rejected')>Don't need</option>
                                </select>
                            @else
                                {!! $l->statusBadge() !!}
                            @endif
                        </td>
                    </tr>
                @endforeach</tbody>
                <tfoot>
                    <tr><td colspan="4" class="text-end">Subtotal</td><td class="text-end">{{ format_money($quote->subtotal) }}</td><td colspan="2"></td></tr>
                    <tr><td colspan="4" class="text-end">VAT</td><td class="text-end">{{ format_money($quote->tax_total) }}</td><td colspan="2"></td></tr>
                    <tr><td colspan="4" class="text-end strong">Total</td><td class="text-end strong">{{ format_money($quote->total) }}</td><td colspan="2"></td></tr>
                </tfoot>
            </table></div>
        </div>

        @if ($canAccept)
            <div class="card">
                <div class="card-header"><h2 class="card-title">Accept selected lines</h2></div>
                <div class="card-body">
                    <div class="form-grid">
                        <div class="form-group"><label class="label" for="customer_reference">Your order / LPO number</label><input id="customer_reference" name="customer_reference" class="input" maxlength="60" value="{{ old('customer_reference', $quote->customer_reference) }}"></div>
                        <div class="form-group"><label class="label" for="required_date">Needed by</label><input id="required_date" type="date" name="required_date" class="input" min="{{ today()->toDateString() }}" value="{{ old('required_date') }}"></div>
                        <div class="form-group"><label class="label" for="delivery_address">Delivery address (if delivering)</label><input id="delivery_address" name="delivery_address" class="input" maxlength="255" value="{{ old('delivery_address') }}"></div>
                        <div class="form-group"><label class="label" for="notes">Note to us</label><input id="notes" name="notes" class="input" maxlength="500" value="{{ old('notes') }}"></div>
                    </div>
                    <label class="check"><input type="checkbox" name="agree" value="1" required> I accept the lines marked "Accept" at the prices shown, on the terms of this quotation.</label>
                    <p class="hint">Your order is created straight away; we confirm it (stock, credit) and let you know. Lines you leave as "Decide later" stay open until the quotation expires.</p>
                </div>
                <div class="card-footer-bar card-actions"><button type="submit" class="btn btn-primary btn-sm" data-loading-text="Sending…"><x-icon name="check"/> Accept and place order</button></div>
            </div>
        @elseif ($quote->isOpenForAcceptance() && $portalCustomer->status === 'blocked')
            <div class="notice"><x-icon name="alert"/><span>Your account is on hold — please contact us to accept this quotation.</span></div>
        @endif
    </form>

    @if ($quote->acceptances->isNotEmpty())
        <div class="card mt-3">
            <div class="card-header"><h2 class="card-title">Orders from this quotation</h2></div>
            <ul class="activity-list">@foreach ($quote->acceptances as $a)
                <li>@if ($a->order)<a href="{{ route('portal.orders.show', $a->order->id) }}" class="activity-text strong">{{ $a->order->number }}</a> {!! $a->order->statusBadge() !!}@endif
                    <span class="muted small">accepted by {{ $a->accepted_by_name }} · {{ local_datetime($a->accepted_at) }}</span></li>
            @endforeach</ul>
        </div>
    @endif
    @if ($quote->terms)<div class="card mt-3"><div class="card-body small muted" style="white-space:pre-line">{{ $quote->terms }}</div></div>@endif
@endsection
