<form method="POST" action="{{ route('suppliers.update', $supplier) }}" class="stack" data-loading novalidate autocomplete="off">
    @csrf @method('PUT')
    @include('suppliers.partials.form', ['readonly' => ! $canEdit])
    @if ($canEdit)
        <div class="form-actions">
            <button type="submit" class="btn btn-primary btn-sm" data-loading-text="Saving…"><x-icon name="check"/> Save</button>
        </div>
    @endif
</form>
