@extends('pdf.layout')
@php
    $i = $invoice; $cr = $i->isCredit(); $sg = $cr ? -1 : 1;
    $copy = ($copy ?? false);
    $dash = fn (?string $v) => $v ? implode('-', str_split(strtoupper($v), 4)) : '—';
    // TIS spec 6.21/6.22: rates > 0 always printed; zero / exempt / non-VAT only when used on this receipt.
    $taxRows = ['A' => ['EX', 0], 'B' => ['16%', 16], 'C' => ['0%', 0], 'D' => ['Non-VAT', 0], 'E' => ['8%', 8]];
    $byCode = $i->lines->groupBy(fn ($l) => $l->etims_tax_code ?: 'B');
    $methods = \Illuminate\Support\Facades\DB::table('allocations')->join('payments', 'payments.id', '=', 'allocations.payment_id')
        ->where('allocations.invoice_id', $cr ? $i->original_invoice_id : $i->id)->pluck('payments.method')->unique()->values();
    $payLabel = $methods->isNotEmpty() ? $methods->map(fn ($m) => strtoupper(['mpesa' => 'M-Pesa', 'bank' => 'Bank'][$m] ?? $m))->implode(' / ')
        : (($i->due_date && $i->due_date->gt($i->invoice_date)) ? 'CREDIT' : 'CASH');
    $m = fn ($v) => number_format($sg * (float) $v, 2);
@endphp
@section('title', $cr ? 'CREDIT NOTE' : 'TAX INVOICE')
@section('number', $i->number)
@section('meta')
    <tr><td class="k">Date</td><td class="right">{{ $i->invoice_date->format('d M Y') }}</td></tr>
    @if (! $cr && $i->due_date)<tr><td class="k">Due</td><td class="right">{{ $i->due_date->format('d M Y') }}</td></tr>@endif
    <tr><td class="k">Seller PIN</td><td class="right">{{ setting('organization.kra_pin') ?: '—' }}</td></tr>
    @if ($cr && $i->original)<tr><td class="k">Credits invoice</td><td class="right">{{ $i->original->number }}</td></tr>
        <tr><td class="k">Original CU invoice no.</td><td class="right">{{ $i->original->etims_invoice_no ?: '—' }}</td></tr>@endif
    <tr><td class="k">Receipt label</td><td class="right">{{ $copy ? 'C' : 'N' }}{{ $cr ? 'C' : 'S' }}</td></tr>
    @if ($i->order)<tr><td class="k">Order</td><td class="right">{{ $i->order->number }}</td></tr>@endif
    @if ($i->customer_reference)<tr><td class="k">Your ref.</td><td class="right">{{ $i->customer_reference }}</td></tr>@endif
@endsection
@section('content')
<table width="100%"><tr>
    <td width="58%" class="box"><div class="box-title">{{ $cr ? 'Credited to' : 'Bill to' }}</div>
        <span class="strong">{{ $i->customer_name }}</span> ({{ $i->customer?->code }})<br>
        PIN {{ $i->customer_pin ?: '—' }}<br>{{ collect([$i->customer?->phone, $i->customer?->email])->filter()->implode(' · ') }}</td>
    <td width="2%"></td>
    <td width="40%" class="box"><div class="box-title">SCU information</div>
        @if ($i->etims_status === 'transmitted')
            <table width="100%" class="scu"><tr><td style="vertical-align:top">
                @if ($i->etims_sdc_at)Date: {{ $i->etims_sdc_at->timezone('Africa/Nairobi')->format('d/m/Y') }} Time: {{ $i->etims_sdc_at->timezone('Africa/Nairobi')->format('H:i:s') }}<br>@endif
                SCU ID: {{ $i->etims_cu_serial ?: '—' }}<br>
                CU invoice no.: <span class="strong">{{ $i->etims_invoice_no }}</span><br>
                @if ($i->etims_rcpt_no)Receipt counter: {{ $i->etims_rcpt_no }}/{{ $i->etims_total_rcpt_no ?: '—' }} {{ $cr ? 'NC' : 'NS' }}<br>@endif
                @if ($i->etims_mrc_no)MRC: {{ $i->etims_mrc_no }}<br>@endif
                Internal data:<br><span class="mono small">{{ $dash($i->etims_internal_data) }}</span><br>
                Receipt signature:<br><span class="mono small">{{ $dash($i->etims_signature) }}</span>
            </td>@if ($i->etims_qr)<td width="30%" style="vertical-align:top;text-align:right"><barcode code="{{ $i->etims_qr }}" type="QR" size="0.8" error="M" disableborder="1" /></td>@endif</tr></table>
        @else
            <span class="muted">Awaiting KRA signature — not a valid tax invoice until signed.</span>
        @endif
    </td>
</tr></table>
<table class="lines">
    <thead><tr><th width="5%">#</th><th>Description</th><th width="10%" class="right">Qty</th><th width="13%" class="right">Unit price</th><th width="8%" class="right">VAT</th><th width="14%" class="right">Amount</th></tr></thead>
    <tbody>@foreach ($i->lines as $l)
        <tr class="{{ $loop->even ? 'alt' : '' }}"><td>{{ $l->line_no }}</td><td>{{ $l->description }}</td>
            <td class="right">{{ rtrim(rtrim(number_format((float) $l->quantity, 4), '0'), '.') }} {{ $l->unit }}</td><td class="right">{{ number_format((float) $l->unit_price, 2) }}</td>
            <td class="right">{{ rtrim(rtrim(number_format((float) $l->tax_rate, 2), '0'), '.') }}% {{ $l->etims_tax_code }}</td><td class="right">{{ $m($l->line_total) }}</td></tr>
    @endforeach</tbody>
</table>
<table width="100%" class="totals"><tr>
    <td width="55%" style="vertical-align:top">
        @if ($cr && $i->reason)<div class="box-title">Reason</div>{{ $i->reason }}@endif
        @if (! $cr)<div class="box-title">How to pay</div>M-Pesa / bank: use account number <span class="strong">{{ $i->number }}</span>.@endif
    </td>
    <td width="45%"><table width="100%">
        <tr><td>Sub total (excl. VAT)</td><td class="right">KES {{ $m($i->subtotal) }}</td></tr>
        <tr><td>VAT</td><td class="right">{{ $m($i->tax_total) }}</td></tr>
        <tr class="grand"><td>{{ $cr ? 'Credit total' : 'Total' }}</td><td class="right">KES {{ $m($i->total) }}</td></tr>
        <tr><td>Payment method</td><td class="right">{{ $payLabel }} {{ $m($i->total) }}</td></tr>
        <tr><td>Items number</td><td class="right">{{ $i->lines->count() }}</td></tr>
        @if (! $cr && (float) $i->allocated > 0)<tr><td>Paid / credited</td><td class="right">{{ number_format((float) $i->allocated, 2) }}</td></tr><tr><td class="strong">Balance due</td><td class="right strong">{{ number_format((float) $i->balance, 2) }}</td></tr>@endif
    </table></td>
</tr></table>
<table class="lines" style="margin-top:4mm;width:60%">
    <thead><tr><th>Rate</th><th class="right">Taxable amount</th><th class="right">VAT</th></tr></thead>
    <tbody>@foreach ($taxRows as $code => [$label, $rate])
        @php($ls = $byCode->get($code, collect()))
        @if ($rate > 0 || $ls->isNotEmpty())
            <tr><td>{{ $code }} · {{ $label }}</td><td class="right">{{ $m($ls->sum(fn ($l) => (float) $l->line_total + (float) $l->tax_amount)) }}</td><td class="right">{{ $m($ls->sum('tax_amount')) }}</td></tr>
        @endif
    @endforeach</tbody>
</table>
<table width="100%" style="margin-top:3mm"><tr><td class="box small">
    <div class="box-title">TIS information</div>
    Receipt number: {{ $i->number }} · Date: {{ ($i->issued_at ?? $i->created_at)?->timezone('Africa/Nairobi')->format('d/m/Y') }} Time: {{ ($i->issued_at ?? $i->created_at)?->timezone('Africa/Nairobi')->format('H:i:s') }}
    · TIS: {{ config('app.name') }} {{ config('app.version', '1.0') }}
</td></tr></table>
@if ($copy)
    <div style="text-align:center;font-size:20pt;font-weight:bold;margin-top:5mm">THIS IS NOT AN OFFICIAL RECEIPT</div>
@endif
@if ($cr)<div class="small muted" style="margin-top:3mm">Credit note is approved only for the original sales receipt.</div>@endif
@endsection
