@extends('layouts.app')
@section('title', 'New product')

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('products.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to products</a>
            <h1>New product</h1>
            <p>Start with the core record. Specifications, numbers, fitment and images come next; the product stays a draft until you activate it.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('products.store') }}" class="stack" data-loading novalidate autocomplete="off">
        @csrf

        @if ($duplicates->isNotEmpty())
            <div class="card key-reveal">
                <div class="card-header"><h2 class="card-title"><x-icon name="alert"/> Possible duplicates</h2></div>
                <div class="card-body">
                    <p class="muted mt-0">These products look like the one you are adding. Open them to check before creating another.</p>
                    <table class="table table-striped table-sm fs-sm" data-datatable data-paging="false" data-searching="false">
                        <thead><tr><th>SKU</th><th>Name</th><th>Status</th><th>Why</th></tr></thead>
                        <tbody>
                        @foreach ($duplicates as $dup)
                            <tr>
                                <td><a href="{{ route('products.show', $dup['product']) }}" target="_blank" class="mono strong">{{ $dup['product']->sku }}</a></td>
                                <td>{{ $dup['product']->name }}</td>
                                <td>{!! $dup['product']->statusBadge() !!}</td>
                                <td class="muted">{{ $dup['reason'] }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    <label class="check mt-2"><input type="checkbox" name="confirm_duplicates" value="1"> It is a different product — create it anyway</label>
                </div>
            </div>
        @endif

        <div class="card">
            <div class="card-header"><h2 class="card-title">Product details</h2></div>
            <div class="card-body">
                @include('products.partials.core-fields', ['canEdit' => true])
            </div>
        </div>

        <div class="form-actions">
            <a href="{{ route('products.index') }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary" data-loading-text="Saving…"><x-icon name="check"/> Create draft</button>
        </div>
    </form>
@endsection
