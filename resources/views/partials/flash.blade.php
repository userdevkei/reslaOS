@if (session('status'))
    <div class="alert alert-success" role="status" data-autohide>
        <x-icon name="check"/><span>{{ session('status') }}</span>
        <button type="button" class="alert-close" data-dismiss aria-label="Dismiss"><x-icon name="x"/></button>
    </div>
@endif
@if (session('error'))
    <div class="alert alert-error" role="alert">
        <x-icon name="alert"/><span>{{ session('error') }}</span>
        <button type="button" class="alert-close" data-dismiss aria-label="Dismiss"><x-icon name="x"/></button>
    </div>
@endif
