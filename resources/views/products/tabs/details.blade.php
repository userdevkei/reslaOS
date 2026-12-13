@if ($problems)
    <div class="notice">
        <x-icon name="alert"/>
        <span><span class="strong">Before this product can be activated:</span> {{ implode(' ', $problems) }}</span>
    </div>
@endif

<form method="POST" action="{{ route('products.update', $product) }}" class="stack" data-loading novalidate autocomplete="off">
    @csrf @method('PUT')
    <div class="card">
        <div class="card-header"><h2 class="card-title">Product details</h2></div>
        <div class="card-body">
            @include('products.partials.core-fields')
        </div>
    </div>
    @if ($canEdit)
        <div class="form-actions">
            <button type="submit" class="btn btn-primary" data-loading-text="Saving…"><x-icon name="check"/> Save</button>
        </div>
    @endif
</form>
