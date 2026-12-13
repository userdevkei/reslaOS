@extends('layouts.app')
@section('title', 'Stock on hold')
@php use App\Models\StockHold; use App\Services\Stock\Qty; @endphp

@section('content')
    <div class="page-header">
        <div>
            <h1>Stock on hold</h1>
            <p>Stock in quarantine cannot be sold or reserved. Every hold has an owner, a reason and a review date; releasing or writing it off needs a second person.</p>
        </div>
        <div class="header-actions">
            @php $over = $holds->filter->isOverdue()->count(); @endphp
            @if ($over)<span class="badge badge-danger">{{ $over }} past review date</span>@endif
            <a href="{{ route('stock.index') }}" class="btn btn-sm"><x-icon name="arrow-left"/> Stock</a>
        </div>
    </div>

    @if ($canHold)
        <details class="card" @if ($errors->any()) open @endif>
            <summary class="card-header"><h2 class="card-title">Place stock on hold</h2></summary>
            <form method="POST" action="{{ route('stock-holds.store') }}" enctype="multipart/form-data" data-loading novalidate>
                @csrf
                <div class="card-body"><div class="form-grid">
                    <div class="form-group">
                        <label class="label" for="h_product">Product <span class="req">*</span></label>
                        <select id="h_product" name="product_id" data-remote="{{ route('products.search') }}" class="@error('product_id') is-invalid @enderror"><option value="">SKU, OEM no. or name…</option></select>
                        @error('product_id')<span class="error">{{ $message }}</span>@enderror
                    </div>
                    @include('partials.forms.select', ['name' => 'warehouse_id', 'label' => 'Warehouse', 'required' => true, 'options' => $warehouses, 'empty' => 'Choose…'])
                    @include('partials.forms.field', ['name' => 'quantity', 'label' => 'Quantity', 'type' => 'number', 'required' => true])
                    @include('partials.forms.field', ['name' => 'lot', 'label' => 'Lot / serial', 'maxlength' => 60, 'hint' => 'Only for batch / serial-tracked parts'])
                    @include('partials.forms.select', ['name' => 'reason', 'label' => 'Reason', 'required' => true, 'options' => StockHold::REASONS, 'empty' => 'Choose…'])
                    @include('partials.forms.select', ['name' => 'owner_id', 'label' => 'Owner (resolves it)', 'required' => true, 'options' => $users, 'value' => auth()->id()])
                    @include('partials.forms.field', ['name' => 'review_by', 'label' => 'Review by', 'type' => 'date', 'required' => true, 'value' => today()->addDays(7)->toDateString()])
                    @include('partials.forms.field', ['name' => 'evidence', 'label' => 'Photo / document', 'type' => 'file'])
                    @include('partials.forms.field', ['name' => 'note', 'label' => 'What is wrong', 'type' => 'textarea', 'required' => true, 'full' => true])
                </div></div>
                <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm"><x-icon name="lock"/> Put on hold</button></div>
            </form>
        </details>
    @endif

    <div class="card">
        <form class="filters-inline" method="GET">
            <div class="form-group"><label class="label" for="flt_status">Show</label>
                <select id="flt_status" name="status" onchange="this.form.submit()">
                    <option value="open" @selected($status === 'open')>Open holds</option>
                    @foreach (StockHold::STATUSES as $v => [$l])<option value="{{ $v }}" @selected($status === $v)>{{ $l }}</option>@endforeach
                    <option value="all" @selected($status === 'all')>All</option>
                </select></div>
        </form>
        <div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable data-order='[[7,"asc"]]'>
            <thead><tr><th>#</th><th>Hold</th><th>Product</th><th>Where</th><th class="text-end">Qty</th><th>Reason</th><th>Owner</th><th>Review by</th><th>Status</th><th data-orderable="false" data-searchable="false" data-class="text-end"></th></tr></thead>
            <tbody>
            @foreach ($holds as $h)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td class="mono">{{ $h->number }}<div class="muted small">{{ $h->placer?->name }} · {{ local_datetime($h->placed_at) }}</div></td>
                    <td><a href="{{ route('products.show', $h->product) }}" class="sku-link">{{ $h->product->sku }}</a><div class="muted small">{{ $h->product->name }}</div></td>
                    <td>{{ $h->warehouse?->name }}@if ($h->bin)<div class="muted small mono">{{ $h->bin->code }}</div>@endif @if ($h->lot)<div class="muted small mono">Lot {{ $h->lot }}</div>@endif</td>
                    <td class="text-end">{{ Qty::show($h->quantity) }}</td>
                    <td>{{ StockHold::REASONS[$h->reason] ?? $h->reason }}<div class="muted small">{{ \Illuminate\Support\Str::limit($h->note, 80) }}</div></td>
                    <td>{{ $h->owner?->name ?? '—' }}</td>
                    <td data-order="{{ $h->review_by->toDateString() }}" class="{{ $h->isOverdue() ? 'text-danger' : '' }}">{{ $h->review_by->format('d M Y') }}@if ($h->isOverdue()) <span class="badge badge-danger">Overdue</span>@endif</td>
                    <td>{!! $h->statusBadge() !!}
                        @if ($h->release_to)<div class="small">{{ StockHold::RELEASE_TO[$h->release_to] }}</div><div class="muted small">{{ $h->requester?->name }}: {{ \Illuminate\Support\Str::limit($h->release_note, 80) }}</div>@endif
                        @if ($h->releaser)<div class="muted small">Approved by {{ $h->releaser->name }} · {{ local_datetime($h->released_at) }}</div>@endif</td>
                    <td><div class="actions">
                        @if ($canHold && $h->status === 'held')
                            <details class="inline-pop"><summary class="btn btn-secondary btn-sm">Request release</summary>
                                <form method="POST" action="{{ route('stock-holds.request', $h) }}" class="inline-pop-body stack-sm">@csrf
                                    <select name="release_to" class="input input-sm" aria-label="Release to">@foreach (StockHold::RELEASE_TO as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select>
                                    <input type="text" name="release_note" class="input input-sm" maxlength="500" required placeholder="Outcome of the check" aria-label="Outcome">
                                    <button class="btn btn-primary btn-sm">Request</button>
                                </form></details>
                        @endif
                        @if ($canRelease && $h->status === 'release_requested' && ($h->release_requested_by !== auth()->id() || auth()->user()->is_platform_admin))
                            <form method="POST" action="{{ route('stock-holds.approve', $h) }}" data-confirm="{{ StockHold::RELEASE_TO[$h->release_to] }} — {{ $h->product->sku }} × {{ Qty::show($h->quantity) }}?" data-confirm-button="Approve" data-confirm-tone="primary">@csrf
                                <input type="hidden" name="decision" value="approve"><button class="btn btn-primary btn-sm">Approve</button></form>
                            <details class="inline-pop"><summary class="btn btn-ghost-danger btn-sm">Reject</summary>
                                <form method="POST" action="{{ route('stock-holds.approve', $h) }}" class="inline-pop-body stack-sm">@csrf
                                    <input type="hidden" name="decision" value="reject">
                                    <input type="text" name="note" class="input input-sm" maxlength="255" required placeholder="Why" aria-label="Why"><button class="btn btn-danger btn-sm">Reject</button>
                                </form></details>
                        @endif
                    </div></td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
    </div>
@endsection
