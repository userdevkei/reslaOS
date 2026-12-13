<form method="POST" action="{{ route('customers.update', $customer) }}" class="stack" data-loading novalidate autocomplete="off">
    @csrf @method('PUT')
    @include('customers.partials.form', ['readonly' => ! $canEdit])
    @if ($canEdit)<div class="form-actions"><button type="submit" class="btn btn-primary btn-sm" data-loading-text="Saving…"><x-icon name="check"/> Save</button></div>@endif
</form>
