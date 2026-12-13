<div class="actions">
    <a href="{{ route('integrations.webhooks.show', $event) }}" class="btn btn-secondary btn-sm">View</a>
    @if (in_array($event->status, ['failed', 'received'], true) && auth()->user()->can('integrations.manage'))
        <form method="POST" action="{{ route('integrations.webhooks.reprocess', $event) }}" data-confirm="Re-queue this webhook for processing? Handlers are idempotent, so nothing is applied twice." data-confirm-button="Re-queue" data-confirm-tone="primary">
            @csrf
            <button type="submit" class="btn btn-ghost btn-sm" aria-label="Re-queue"><x-icon name="refresh"/></button>
        </form>
    @endif
</div>
