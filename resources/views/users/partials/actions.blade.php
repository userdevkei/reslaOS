{{-- Rendered server-side into the DataTables "actions" column. --}}
@php $locked = $user->is_platform_admin && ! $me->is_platform_admin; @endphp
<div class="actions">
    @if ($user->trashed())
        @if (! $locked && $me->can('users.restore'))
            <form method="POST" action="{{ route('users.restore', $user) }}"
                  data-confirm="Restore {{ $user->name }}? They can sign in again if their account is active." data-confirm-button="Restore" data-confirm-tone="primary">
                @csrf
                <button type="submit" class="btn btn-secondary btn-sm"><x-icon name="restore"/> Restore</button>
            </form>
        @endif
    @else
        @if (! $locked && $me->can('users.update'))
            <a href="{{ route('users.edit', $user) }}" class="btn btn-secondary btn-sm"><x-icon name="edit"/> Edit</a>
        @endif
        @if (! $locked && ! $me->is($user) && $me->can('users.delete'))
            <form method="POST" action="{{ route('users.destroy', $user) }}"
                  data-confirm="Delete {{ $user->name }}? They will be signed out and unable to sign in. You can restore them later." data-confirm-button="Delete user">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-ghost-danger btn-sm" aria-label="Delete {{ $user->name }}"><x-icon name="trash"/></button>
            </form>
        @endif
    @endif
</div>
