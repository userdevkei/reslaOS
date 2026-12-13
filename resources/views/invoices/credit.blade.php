@extends('layouts.app')
@section('title', 'Credit note for ' . $inv->number)
@section('content')
    <div class="page-header"><div><a href="{{ route('invoices.show', $inv) }}" class="back-link"><x-icon name="arrow-left"/> {{ $inv->number }}</a><h1>Credit note against {{ $inv->number }}</h1>
        <p>{{ $inv->customer_name }} · Approved before it reduces what the customer owes; it settles {{ $inv->number }} first, the rest becomes customer credit.</p></div></div>
    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif
    <form method="POST" action="{{ route('invoices.credit.store', $inv) }}" class="card" novalidate data-credit-form>@csrf
        <div class="dt-wrap"><table class="table table-striped table-sm fs-sm">
            <thead><tr><th>#</th><th>Description</th><th class="text-end">Invoiced</th><th class="text-end">Unit price</th><th>Credit qty</th><th>Back to stock</th></tr></thead>
            <tbody>@foreach ($inv->lines as $l)
                <tr><td>{{ $l->line_no }}</td><td class="wrap">{{ $l->description }}</td><td class="text-end">{{ (float) $l->quantity }}</td><td class="text-end">{{ number_format((float) $l->unit_price, 2) }}</td>
                    <td data-label="Credit qty"><input type="number" step="any" min="0" max="{{ (float) $l->quantity }}" name="qty[{{ $l->id }}]" value="{{ old("qty.{$l->id}") }}" class="input input-sm" aria-label="Credit quantity" style="max-width:110px" data-credit-qty="{{ $l->id }}"></td>
                    <td data-label="Back to stock">
                        @if ($stocked[$l->id] ?? false)
                            <input type="number" step="any" min="0" max="{{ (float) $l->quantity }}" name="return[{{ $l->id }}]" value="{{ old("return.{$l->id}") }}" class="input input-sm" aria-label="Quantity coming back to stock" style="max-width:110px" placeholder="0" data-credit-return="{{ $l->id }}">
                        @else
                            <span class="muted small">{{ $l->product_id ? 'Not issued from stock' : 'Service' }}</span>
                        @endif
                    </td></tr>
            @endforeach</tbody></table></div>
        <div class="card-body"><div class="form-grid">
            @include('partials.forms.field', ['name' => 'reason', 'label' => 'Reason', 'required' => true, 'maxlength' => 255, 'placeholder' => 'e.g. Goods returned unused; wrong part supplied; price correction'])
            @include('partials.forms.select', ['name' => 'return_state', 'label' => 'Condition of returned goods', 'options' => \App\Services\Finance\CreditReturnService::STATES, 'value' => old('return_state', 'available')])
        </div>
        <ul class="line-hints">
            <li><strong>Back to stock</strong>: goods physically returned. They go back to the warehouse, bin and batch/serial they were sold from, at the cost they left at, when the credit note is approved.</li>
            <li>Leave it at 0 for a price correction, or goods the customer keeps. Quarantine holds stock for inspection; damaged stock cannot be sold.</li>
        </ul></div>
        <div class="card-footer-bar"><button class="btn btn-primary btn-sm">Submit credit note</button></div>
    </form>
    <script>
        // Typing a credit quantity pre-fills "back to stock" with the same quantity (edit it for price-only credits).
        document.querySelectorAll('[data-credit-qty]').forEach(function (q) {
            q.addEventListener('input', function () {
                var r = document.querySelector('[data-credit-return="' + q.getAttribute('data-credit-qty') + '"]');
                if (r && !r.dataset.touched) r.value = q.value;
            });
        });
        document.querySelectorAll('[data-credit-return]').forEach(function (r) { r.addEventListener('input', function () { r.dataset.touched = '1'; }); });
    </script>
@endsection
