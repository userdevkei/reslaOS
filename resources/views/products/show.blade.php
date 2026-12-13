@extends('layouts.app')
@section('title', $product->sku . ' — ' . $product->name)

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('products.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to products</a>
            <h1><span class="mono">{{ $product->sku }}</span> {!! $product->statusBadge() !!}</h1>
            <p>{{ $product->name }} · {{ $product->category?->path }}</p>
        </div>
        <div class="header-actions">
            @if ($canEdit)
                @foreach (['active' => ['Activate', 'primary', 'check'], 'inactive' => ['Deactivate', 'secondary', 'x'], 'discontinued' => ['Discontinue', 'secondary', 'archive']] as $target => [$label, $tone, $icon])
                    @continue($product->status === $target || ($product->status === 'superseded' && $target === 'active'))
                    @continue($product->status === 'draft' && $target === 'inactive')
                    <form method="POST" action="{{ route('products.status', $product) }}"
                          @if ($target !== 'active') data-confirm="{{ $label }} {{ $product->sku }}? It will no longer be offered for sale." data-confirm-button="{{ $label }}" @endif>
                        @csrf @method('PUT')
                        <input type="hidden" name="status" value="{{ $target }}">
                        <button type="submit" class="btn btn-{{ $tone }}"><x-icon :name="$icon"/> {{ $label }}</button>
                    </form>
                @endforeach
            @endif
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert-error" role="alert">
            <x-icon name="alert"/>
            <span>@foreach (array_unique($errors->all()) as $message){{ $message }}@if (! $loop->last)<br>@endif @endforeach</span>
        </div>
    @endif

    @if (! $product->isSellable())
        <div class="notice">
            <x-icon name="repeat"/>
            <span>
                @if ($suggestion['sell'] && ! $suggestion['sell']->is($product))
                    Not for sale — sell <a href="{{ route('products.show', $suggestion['sell']) }}" class="sku-link">{{ $suggestion['sell']->sku }}</a> ({{ $suggestion['sell']->name }}) instead. {{ $suggestion['reason'] }}
                @else
                    Not for sale: {{ $suggestion['reason'] }}
                @endif
                @if ($suggestion['alternatives']->isNotEmpty())
                    Interchangeable: @foreach ($suggestion['alternatives'] as $alt)<a href="{{ route('products.show', $alt) }}" class="sku-link">{{ $alt->sku }}</a>@if (! $loop->last), @endif @endforeach.
                @endif
            </span>
        </div>
    @endif

    <nav class="tabs" aria-label="Product sections">
        @foreach ($tabs as $key => [$label, $icon])
            @continue($key === 'history' && ! auth()->user()->can('audit.view'))
            @continue($key === 'stock' && ! auth()->user()->can('stock.view'))
            <a href="{{ route('products.show', [$product, $key]) }}" class="tab {{ $tab === $key ? 'active' : '' }}" @if ($tab === $key) aria-current="page" @endif>
                <x-icon :name="$icon"/> {{ $label }}
            </a>
        @endforeach
    </nav>

    <div class="product-layout">
        <div class="stack">
            @include('products.tabs.' . $tab)
        </div>

        <aside class="stack">
            <div class="card product-aside">
                @php $primary = $product->primaryImage()->first(); @endphp
                <a href="{{ route('products.show', [$product, 'images']) }}" class="product-hero">
                    @if ($primary)
                        <img src="{{ $primary->url() }}" alt="{{ $product->name }}">
                    @else
                        <span class="placeholder"><x-icon name="image"/><span class="small">No image yet</span></span>
                    @endif
                </a>
                <div class="card-body">
                    <dl class="kv">
                        <dt>OEM no.</dt><dd class="mono">{{ $product->oem_number ?: '—' }}</dd>
                        <dt>Brand</dt><dd>{{ $product->brand?->name ?? '—' }}</dd>
                        <dt>Genuine / equiv.</dt><dd>{{ \App\Models\Product::GENUINENESS[$product->genuineness] ?? $product->genuineness }}</dd>
                        <dt>Unit / tax</dt><dd>{{ $product->baseUnit?->code }} · {{ $product->taxClass?->code }}</dd>
                        <dt>Type</dt><dd>{{ \App\Models\Product::TYPES[$product->product_type] ?? $product->product_type }}</dd>
                        <dt>Source</dt><dd>{{ \App\Models\Product::SOURCES[$product->source] ?? $product->source }}@if ($product->source_reference)<div class="muted small">{{ $product->source_reference }}</div>@endif</dd>
                        <dt>ID</dt><dd class="mono">{{ $product->id }}</dd>
                        <dt>Created</dt><dd>{{ local_datetime($product->created_at) }}@if ($product->creator)<div class="muted small">by {{ $product->creator->name }}</div>@endif</dd>
                        <dt>Updated</dt><dd>{{ local_datetime($product->updated_at) }}</dd>
                    </dl>
                </div>
            </div>

            @can('products.delete')
                @if ($product->status === 'draft')
                    <div class="card">
                        <div class="card-body">
                            <form method="POST" action="{{ route('products.destroy', $product) }}"
                                  data-confirm="Delete draft {{ $product->sku }} with its images and documents? This cannot be undone." data-confirm-button="Delete">
                                @csrf @method('DELETE')
                                <button type="submit" class="btn btn-ghost-danger btn-block"><x-icon name="trash"/> Delete draft</button>
                            </form>
                        </div>
                    </div>
                @endif
            @endcan
        </aside>
    </div>
@endsection
