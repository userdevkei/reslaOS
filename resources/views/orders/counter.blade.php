@extends('layouts.app')
@section('title', 'Counter sale')

@section('content')
    <div class="page-header">
        <div><a href="{{ route('orders.index') }}" class="back-link"><x-icon name="arrow-left"/> Sales orders</a>
            <h1>Counter sale</h1>
            <p>Sell to a customer at the shop — no quotation. Prices come from the price lists; discounts within your own limit; stock is issued on the spot.</p></div>
    </div>
    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif

    <form method="POST" action="{{ route('orders.counter.store') }}" id="counter-form" data-loading novalidate>
        @csrf
        <div class="product-layout">
            <div class="stack">
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Customer</h2>
                        <div class="segmented" role="radiogroup">
                            @foreach (['walk_in' => 'Walk-in (no details)', 'existing' => 'Existing customer', 'new' => 'New customer'] as $k => $l)
                                <label class="seg-radio"><input type="radio" name="who" value="{{ $k }}" @checked(old('who', 'walk_in') === $k)> {{ $l }}</label>
                            @endforeach
                        </div></div>
                    <div class="card-body">
                        <div class="form-grid">
                            @include('partials.forms.select', ['name' => 'warehouse_id', 'label' => 'Sell from', 'options' => $warehouses, 'value' => $defaultWarehouse, 'required' => true])
                            <div class="form-group" data-show-if="who:existing">
                                <label class="label" for="c_customer">Customer</label>
                                <select id="c_customer" name="customer_id" data-remote="{{ route('customers.search') }}" data-placeholder="Name, code, phone, KRA PIN or reg. no.">
                                    <option value="">Name, code, phone, KRA PIN or reg. no.</option>
                                    @if (old('customer_id'))<option value="{{ old('customer_id') }}" selected>{{ \App\Models\Customer::find(old('customer_id'))?->name }}</option>@endif
                                </select>
                                <span class="hint">Their own prices and credit account apply.</span>
                            </div>
                        </div>
                        <div class="form-grid" data-show-if="who:new">
                            @include('partials.forms.field', ['name' => 'new_name', 'label' => 'Full name', 'maxlength' => 150, 'required' => true])
                            @include('partials.forms.field', ['name' => 'new_phone', 'label' => 'Phone', 'type' => 'tel', 'required' => true])
                            @include('partials.forms.field', ['name' => 'new_email', 'label' => 'Email (for the receipt)', 'type' => 'email'])
                            @include('partials.forms.field', ['name' => 'new_kra_pin', 'label' => 'KRA PIN (for a tax invoice)', 'maxlength' => 11])
                            @include('partials.forms.switch', ['name' => 'confirm_new', 'label' => 'Not a duplicate of a similar customer', 'hint' => 'Tick only if the system says a similar customer exists and it is a different person.'])
                        </div>
                        <div class="small muted" data-show-if="who:walk_in">Sold on the shared walk-in cash account. Walk-in sales must be paid now and can only include items in stock.</div>
                    </div>
                </div>

                <div class="card" data-repeater data-repeater-next="{{ count(old('lines', [[]])) }}">
                    <div class="card-header"><h2 class="card-title">Items</h2><span class="small muted">Leave price blank for the list price.</span></div>
                    <div class="card-body">
                        <div class="counter-head small muted"><span>Product</span><span>Qty</span><span>Unit price</span><span>Disc %</span><span class="text-end">Amount</span><span></span></div>
                        <div data-repeater-list>
                            @foreach (old('lines', [[]]) as $i => $l)
                                @include('orders.partials.counter-line', ['i' => $i, 'l' => $l])
                            @endforeach
                        </div>
                        <template data-repeater-template>@include('orders.partials.counter-line', ['i' => '__i__', 'l' => []])</template>
                        <button type="button" class="btn btn-secondary btn-sm mt-1" data-repeater-add><x-icon name="plus"/> Add item</button>
                    </div>
                </div>
            </div>

            <aside class="stack">
                <div class="card counter-total">
                    <div class="card-header"><h2 class="card-title">Total</h2></div>
                    <div class="card-body"><dl class="kv">
                        <dt>Subtotal</dt><dd data-t-sub>0.00</dd>
                        <dt>Discount</dt><dd data-t-disc>0.00</dd>
                        <dt>VAT</dt><dd data-t-vat>0.00</dd>
                        <dt class="strong">Total KES</dt><dd class="counter-grand" data-t-total>0.00</dd>
                    </dl></div>
                </div>
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Payment</h2></div>
                    <div class="card-body stack-sm">
                        @include('partials.forms.select', ['name' => 'payment_method', 'label' => 'Paid by', 'options' => $methods, 'value' => old('payment_method', 'cash'), 'required' => true])
                        @include('partials.forms.field', ['name' => 'payment_reference', 'label' => 'Reference', 'maxlength' => 60, 'placeholder' => 'M-Pesa code / card slip / cheque no.', 'showIf' => 'payment_method:mpesa|card|cheque'])
                        @include('partials.forms.field', ['name' => 'amount_tendered', 'label' => 'Cash received', 'type' => 'number', 'step' => 'any', 'showIf' => 'payment_method:cash'])
                        <div class="small" data-show-if="payment_method:cash">Change: <span class="strong" data-t-change>—</span></div>
                        @include('partials.forms.field', ['name' => 'customer_reference', 'label' => 'Customer LPO / reference', 'maxlength' => 60])
                    </div>
                </div>
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Hand-over</h2></div>
                    <div class="card-body stack-sm">
                        @if ($canCollect)
                            @include('partials.forms.switch', ['name' => 'collect_now', 'label' => 'Customer takes the goods now', 'checked' => old('collect_now', true), 'hint' => 'Issues stock and prints the delivery note. Items not in stock go on backorder.'])
                            @include('partials.forms.field', ['name' => 'collected_by', 'label' => 'Collected by', 'maxlength' => 120, 'placeholder' => 'Name (and ID) of the person collecting'])
                        @else
                            <div class="small muted">The store issues the goods from the order page.</div>
                        @endif
                        @include('partials.forms.field', ['name' => 'delivery_address', 'label' => 'Deliver to (if not collecting)', 'maxlength' => 255])
                        @include('partials.forms.field', ['name' => 'notes', 'label' => 'Notes', 'type' => 'textarea', 'maxlength' => 1000])
                    </div>
                    <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm"><x-icon name="check"/> Complete sale</button></div>
                </div>
            </aside>
        </div>
    </form>
@endsection

@push('scripts')
<script>
(function () {
    var form = document.getElementById('counter-form');
    var lookupUrl = @json(route('orders.counter.lookup'));
    var fmt = function (n) { return (Math.round(n * 100) / 100).toLocaleString('en-KE', {minimumFractionDigits: 2, maximumFractionDigits: 2}); };
    var val = function (el) { var v = parseFloat(el && el.value); return isNaN(v) ? null : v; };

    function rowEls(row) {
        return {product: row.querySelector('select[name$="[product_id]"]'), qty: row.querySelector('[data-c-qty]'), price: row.querySelector('[data-c-price]'),
                disc: row.querySelector('[data-c-disc]'), amount: row.querySelector('[data-c-amount]'), info: row.querySelector('[data-c-info]')};
    }

    function totals() {
        var sub = 0, vat = 0, disc = 0;
        form.querySelectorAll('[data-counter-line]').forEach(function (row) {
            var e = rowEls(row), q = val(e.qty) || 0;
            var list = parseFloat(row.dataset.list || '');
            var unit = val(e.price); if (unit === null) unit = isNaN(list) ? 0 : list;
            var net = unit * (1 - (val(e.disc) || 0) / 100), line = Math.round(net * q * 100) / 100;
            sub += line; vat += line * (parseFloat(row.dataset.tax || '0') / 100);
            if (!isNaN(list)) disc += Math.max(0, (list - net) * q);
            e.amount.textContent = line ? fmt(line) : '—';
        });
        var total = Math.round((sub + vat) * 100) / 100;
        form.querySelector('[data-t-sub]').textContent = fmt(sub);
        form.querySelector('[data-t-disc]').textContent = fmt(disc);
        form.querySelector('[data-t-vat]').textContent = fmt(vat);
        form.querySelector('[data-t-total]').textContent = fmt(total);
        var cash = val(form.querySelector('[name="amount_tendered"]'));
        form.querySelector('[data-t-change]').textContent = cash === null ? '—' : (cash >= total ? fmt(cash - total) : 'short by ' + fmt(total - cash));
    }

    function customerId() {
        var who = form.querySelector('[name="who"]:checked');
        return who && who.value === 'existing' ? (form.querySelector('[name="customer_id"]').value || '') : '';
    }

    function lookup(row) {
        var e = rowEls(row);
        if (!e.product.value) { row.dataset.list = ''; e.info.textContent = ''; totals(); return; }
        var p = new URLSearchParams({product_id: e.product.value, warehouse_id: form.querySelector('[name="warehouse_id"]').value, customer_id: customerId(), quantity: val(e.qty) || 1});
        fetch(lookupUrl + '?' + p, {headers: {Accept: 'application/json'}, credentials: 'same-origin'}).then(function (r) { return r.json(); }).then(function (d) {
            row.dataset.list = d.reference_price === null ? '' : d.reference_price;
            row.dataset.tax = d.tax_rate || 0;
            e.price.placeholder = d.reference_price === null ? 'Enter price' : Number(d.reference_price).toFixed(2);
            var q = val(e.qty) || 1, short = d.available + 0.00005 < q;
            e.info.innerHTML = '';
            var s = document.createElement('span');
            s.textContent = (d.source_label || '') + (d.floor !== null && d.floor !== undefined ? ' · floor ' + Number(d.floor).toFixed(2) : '') + ' · ' + d.available + ' ' + (d.unit || '') + ' in stock' + (d.sellable ? '' : ' · NOT SELLABLE');
            if (short || !d.sellable) s.className = 'text-danger strong';
            e.info.appendChild(s);
            totals();
        }).catch(function () { e.info.textContent = 'Price lookup failed.'; });
    }

    form.addEventListener('change', function (ev) {
        var row = ev.target.closest('[data-counter-line]');
        if (row && (ev.target.matches('select[name$="[product_id]"]') || ev.target.matches('[data-c-qty]'))) lookup(row);
        if (ev.target.name === 'warehouse_id' || ev.target.name === 'customer_id' || ev.target.name === 'who') form.querySelectorAll('[data-counter-line]').forEach(lookup);
        totals();
    });
    form.addEventListener('input', function () { totals(); });
    form.addEventListener('click', function (ev) { if (ev.target.closest('[data-repeater-remove]')) setTimeout(totals, 0); });
    form.querySelectorAll('[data-counter-line]').forEach(function (row) { if (rowEls(row).product.value) lookup(row); });
    totals();
})();
</script>
@endpush
