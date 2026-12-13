@extends('layouts.app')
@section('title', 'Product lookup')

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('products.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to products</a>
            <h1>Product lookup</h1>
            <p>Search any number — SKU, OEM, alternate, supplier, barcode — or a vehicle. Each result shows what to sell.</p>
        </div>
    </div>

    <form method="GET" action="{{ route('products.lookup') }}" class="card">
        <div class="card-body">
            <div class="form-grid lookup-grid">
                <div class="form-group span-2">
                    <label class="label" for="q">Part number or name</label>
                    <div class="input-wrap">
                        <x-icon name="search"/>
                        <input id="q" name="q" value="{{ request('q') }}" class="input" placeholder="8-97123-456-0, 897123, oil filter…" autofocus>
                    </div>
                </div>
                @include('partials.forms.select', ['name' => 'vehicle', 'label' => 'Fits vehicle', 'value' => request('vehicle'), 'options' => $models, 'empty' => 'Any vehicle', 'attrs' => 'data-search'])
                @include('partials.forms.field', ['name' => 'year', 'label' => 'Year', 'type' => 'number', 'step' => '1', 'value' => request('year'), 'placeholder' => '2018'])
            </div>
            <div class="inline-form">
                <label class="check"><input type="checkbox" name="verified_only" value="1" @checked(request()->boolean('verified_only'))> Verified fitment only</label>
                <button type="submit" class="btn btn-primary"><x-icon name="search"/> Look up</button>
            </div>
        </div>
    </form>

    @if ($searched)
        <div class="card">
            <div class="card-header"><h2 class="card-title">{{ $results->count() }} {{ str('result')->plural($results->count()) }}</h2>@if ($results->count() === 50)<span class="muted small">Showing the first 50 — refine the search.</span>@endif</div>
            <div class="dt-wrap">
                <table class="table table-striped table-sm fs-sm" data-datatable data-paging="false">
                    <thead>
                        <tr><th>#</th><th data-orderable="false" data-class="cell-thumb"></th><th>Part</th><th>OEM no.</th><th>Brand</th><th>Status</th>@if (request('vehicle'))<th>Fitment</th>@endif<th>Sell</th></tr>
                    </thead>
                    <tbody>
                    @foreach ($results as ['product' => $p, 'suggestion' => $s])
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td>@include('products.partials.thumb', ['product' => $p])</td>
                            <td><a href="{{ route('products.show', $p) }}" class="sku-link">{{ $p->sku }}</a><div class="muted small">{{ $p->name }}</div></td>
                            <td class="mono">{{ $p->oem_number ?? '—' }}</td>
                            <td>{{ $p->brand?->name ?? '—' }}<div class="muted small">{{ \App\Models\Product::GENUINENESS[$p->genuineness] ?? '' }}</div></td>
                            <td>{!! $p->statusBadge() !!}</td>
                            @if (request('vehicle'))
                                @php $best = $p->relationLoaded('fitments') ? $p->fitments->sortByDesc(fn ($f) => ['confirmed' => 2, 'probable' => 1, 'unverified' => 0][$f->confidence()])->first() : null; @endphp
                                <td>@if ($best){!! $best->confidenceBadge() !!}<div class="muted small">{{ $best->years() }}{{ $best->engine_code ? ' · ' . $best->engine_code : '' }}</div>@else — @endif</td>
                            @endif
                            <td>
                                @if ($s['sell'] && $s['sell']->is($p))
                                    <span class="badge badge-success">Sell this part</span>
                                @elseif ($s['sell'])
                                    <a href="{{ route('products.show', $s['sell']) }}" class="sku-link">{{ $s['sell']->sku }}</a>
                                    <div class="muted small">{{ $s['reason'] }}</div>
                                @else
                                    <span class="badge badge-danger">Do not sell</span><div class="muted small">{{ $s['reason'] }}</div>
                                @endif
                                @if ($s['alternatives']->isNotEmpty())
                                    <div class="small">Alt: @foreach ($s['alternatives'] as $alt)<a href="{{ route('products.show', $alt) }}" class="sku-link">{{ $alt->sku }}</a>@if (! $loop->last), @endif @endforeach</div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endsection
