<div class="actions">
    <a href="{{ route('setup.edit', [$resource->key(), $record->getKey()]) }}" class="btn btn-secondary btn-sm">
        @if ($canEdit)<x-icon name="edit"/> Edit @else<x-icon name="eye"/> View @endif
    </a>
    @if ($canEdit)
        <form method="POST" action="{{ route('setup.destroy', [$resource->key(), $record->getKey()]) }}"
              data-confirm="Delete {{ strtolower($resource->singular()) }} &quot;{{ $resource->label($record) }}&quot;? Records in use cannot be deleted — deactivate them instead." data-confirm-button="Delete">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-ghost-danger btn-sm" aria-label="Delete"><x-icon name="trash"/></button>
        </form>
    @endif
</div>
