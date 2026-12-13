@php
    $canManage = auth()->user()->can('supersessions.manage');
    $canVerify = auth()->user()->can('supersessions.verify');
    $chain     = $resolved['chain'];
@endphp

<div class="card">
    <div class="card-header"><h2 class="card-title">Current chain</h2><span class="muted small">Verified links in effect today</span></div>
    <div class="card-body">
        @if ($chain->isEmpty())
            <p class="muted mt-0 mb-0">{{ $product->sku }} is not superseded by a verified link.</p>
        @else
            <ol class="chain">
                <li class="chain-node"><span class="mono strong">{{ $product->sku }}</span> {!! $product->statusBadge() !!}</li>
                @foreach ($chain as $link)
                    <li class="chain-arrow" aria-hidden="true"><x-icon name="arrow-right"/>@if ((float) $link->quantity_ratio !== 1.0)<span class="small">×{{ rtrim(rtrim((string) $link->quantity_ratio, '0'), '.') }}</span>@endif</li>
                    <li class="chain-node {{ $loop->last ? 'is-final' : '' }}">
                        <a href="{{ route('products.show', [$link->newProduct, 'supersession']) }}" class="mono strong">{{ $link->newProduct->sku }}</a> {!! $link->newProduct->statusBadge() !!}
                        <div class="muted small">from {{ $link->effective_from->format('d M Y') }}</div>
                    </li>
                @endforeach
            </ol>
            <p class="mb-0 {{ $resolved['replacement'] ? '' : 'error' }}">
                @if ($resolved['replacement'])
                    Sell <a href="{{ route('products.show', $resolved['replacement']) }}" class="mono strong">{{ $resolved['replacement']->sku }}</a> — {{ $resolved['replacement']->name }}.
                @else
                    {{ $resolved['broken'] }}
                @endif
            </p>
        @endif
    </div>
</div>

@foreach (['outgoing' => ['Replaced by', 'newProduct', 'This product is replaced by…'], 'incoming' => ['Replaces', 'oldProduct', 'Older parts this product replaces']] as $set => [$title, $relation, $sub])
    <div class="card">
        <div class="card-header"><h2 class="card-title">{{ $title }}</h2><span class="muted small">{{ $sub }}</span></div>
        <div class="dt-wrap">
            <table class="table table-striped table-sm fs-sm" data-datatable data-order='[[2,"desc"]]'>
                <thead>
                    <tr><th>Part</th><th>Type</th><th>Effective</th><th>Evidence / reason</th><th>Status</th><th data-orderable="false" data-searchable="false" data-class="text-end">Actions</th></tr>
                </thead>
                <tbody>
                @foreach ($$set as $link)
                    @php $other = $link->{$relation}; @endphp
                    <tr>
                        <td>
                            <a href="{{ route('products.show', [$other, 'supersession']) }}" class="mono strong">{{ $other->sku }}</a> {!! $other->statusBadge() !!}
                            <div class="muted small">{{ $other->name }}@if ((float) $link->quantity_ratio !== 1.0) · ×{{ rtrim(rtrim((string) $link->quantity_ratio, '0'), '.') }} per old part @endif</div>
                        </td>
                        <td>{{ $types[$link->type] ?? $link->type }}</td>
                        <td data-order="{{ $link->effective_from->timestamp }}">{{ $link->effective_from->format('d M Y') }}@if ($link->effective_to) – {{ $link->effective_to->format('d M Y') }}@endif</td>
                        <td>{{ $link->evidence }}@if ($link->reason)<div class="muted small">{{ $link->reason }}</div>@endif</td>
                        <td>
                            {!! $link->statusBadge() !!}
                            <div class="muted small">By {{ $link->creator?->name ?? 'System' }}@if ($link->verifier) · {{ ucfirst($link->status) }} by {{ $link->verifier->name }}@endif</div>
                            @if ($link->verification_note)<div class="muted small">“{{ $link->verification_note }}”</div>@endif
                        </td>
                        <td>@include('supersessions.partials.actions', ['link' => $link, 'canVerify' => $canVerify, 'canManage' => $canManage])</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endforeach

@if ($canManage)
    <form method="POST" action="{{ route('supersessions.store') }}" class="card" data-loading novalidate autocomplete="off">
        @csrf
        <input type="hidden" name="product_id" value="{{ $product->id }}">
        <div class="card-header"><h2 class="card-title">Propose a link</h2><span class="muted small">Takes effect only after someone else verifies it.</span></div>
        <div class="card-body">
            <div class="form-grid">
                @include('partials.forms.select', ['name' => 'direction', 'label' => 'Relationship', 'required' => true, 'value' => 'replaced_by',
                    'options' => ['replaced_by' => $product->sku . ' is replaced by…', 'replaces' => $product->sku . ' replaces (older part)…']])
                @include('partials.forms.select', ['name' => 'other_product_id', 'label' => 'Other part', 'required' => true, 'options' => [], 'empty' => 'Type a SKU, OEM no. or name…',
                    'attrs' => 'data-remote="' . e(route('products.search', ['except' => $product->id])) . '"'])
                @include('partials.forms.select', ['name' => 'type', 'label' => 'Type', 'required' => true, 'value' => 'replaced', 'options' => $types,
                    'hint' => 'One-way: the old part stops selling. Two-way: either may be sold for the other.'])
                @include('partials.forms.field', ['name' => 'quantity_ratio', 'label' => 'Quantity ratio', 'type' => 'number', 'value' => 1, 'required' => true,
                    'hint' => '1 old part = this many new parts (e.g. 2 when one part became a pair).'])
                @include('partials.forms.field', ['name' => 'effective_from', 'label' => 'Effective from', 'type' => 'date', 'value' => now()->toDateString(), 'required' => true])
                @include('partials.forms.field', ['name' => 'effective_to', 'label' => 'Effective to', 'type' => 'date', 'hint' => 'Usually blank.'])
                @include('partials.forms.field', ['name' => 'evidence', 'label' => 'Evidence', 'required' => true, 'maxlength' => 190, 'placeholder' => 'Isuzu service bulletin / EPC reference'])
                @include('partials.forms.field', ['name' => 'reason', 'label' => 'Reason', 'maxlength' => 255, 'placeholder' => 'Improved design, part number change…'])
            </div>
        </div>
        <div class="card-footer-bar">
            <button type="submit" class="btn btn-primary" data-loading-text="Saving…"><x-icon name="repeat"/> Propose link</button>
        </div>
    </form>
@endif
