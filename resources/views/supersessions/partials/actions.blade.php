{{-- $link, $canVerify, $canManage --}}
@php $mine = ! auth()->user()->is_platform_admin && $link->created_by === auth()->id() && config('inventory.supersession.maker_checker', true); @endphp
<div class="actions">
    @if ($link->status === 'pending' && $canVerify && ! $mine)
        <form method="POST" action="{{ route('supersessions.verify', $link) }}"
              data-confirm="Verify {{ $link->getAuditLabel() }}? From {{ $link->effective_from->format('d M Y') }} sales will be offered {{ $link->newProduct?->sku }} instead{{ $link->type === 'replaced' ? ' and ' . $link->oldProduct?->sku . ' will be marked superseded' : '' }}."
              data-confirm-button="Verify" data-confirm-tone="primary">
            @csrf @method('PUT')
            <button type="submit" class="btn btn-primary btn-sm"><x-icon name="check"/> Verify</button>
        </form>
        <details class="inline-pop">
            <summary class="btn btn-ghost-danger btn-sm">Reject</summary>
            <form method="POST" action="{{ route('supersessions.reject', $link) }}" class="inline-pop-body">
                @csrf @method('PUT')
                <input type="text" name="note" class="input" maxlength="255" required placeholder="Reason for rejecting" aria-label="Reason for rejecting">
                <button type="submit" class="btn btn-danger btn-sm">Reject link</button>
            </form>
        </details>
    @elseif ($link->status === 'pending' && $canVerify && $mine)
        <span class="muted small">Awaiting another verifier</span>
    @endif
    @if (in_array($link->status, ['pending', 'verified'], true) && $canManage)
        <form method="POST" action="{{ route('supersessions.end', $link) }}"
              data-confirm="End link {{ $link->getAuditLabel() }}? Replacement suggestions stop{{ $link->applied ? ' and ' . $link->oldProduct?->sku . ' returns to inactive (re-activate it if it is sellable again)' : '' }}."
              data-confirm-button="End link">
            @csrf @method('PUT')
            <button type="submit" class="btn btn-ghost btn-sm" title="End this link"><x-icon name="x"/> End</button>
        </form>
    @endif
</div>
