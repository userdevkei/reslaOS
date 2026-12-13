@if ($r->status === 'active' && $canManage)
    <div class="actions">
        @can('stock.issue')
            <details class="inline-pop">
                <summary class="btn btn-secondary btn-sm">Issue</summary>
                <form method="POST" action="{{ route('stock.reservations.action', [$r, 'issue']) }}" class="inline-pop-body">
                    @csrf
                    <input type="number" step="any" min="0" max="{{ $r->open() }}" name="quantity" value="{{ $r->open() }}" class="input" aria-label="Quantity" style="max-width:90px">
                    <input type="text" name="reference" class="input" maxlength="60" placeholder="Invoice / job card" aria-label="Reference">
                    <button type="submit" class="btn btn-primary btn-sm">Issue</button>
                </form>
            </details>
        @endcan
        <form method="POST" action="{{ route('stock.reservations.action', [$r, 'release']) }}" data-confirm="Release {{ $r->number }}? The stock becomes available again." data-confirm-button="Release">
            @csrf <button type="submit" class="btn btn-ghost btn-sm">Release</button>
        </form>
    </div>
@endif
