@if (in_array($t->status, ['open', 'in_progress'], true))
    <div class="actions">
        @if ($t->url)<a href="{{ $t->url }}" class="btn btn-primary btn-sm">{{ $t->type === 'approval' ? 'Review' : 'Open' }}</a>@endif
        @if (! $t->assignee_id && $t->type !== 'approval')
            <form method="POST" action="{{ route('tasks.action', [$t, 'claim']) }}">@csrf<button type="submit" class="btn btn-secondary btn-sm">Take it</button></form>
        @endif
        @if ($t->type !== 'approval' && ($t->assignee_id === $me->id || $canManage))
            <details class="inline-pop">
                <summary class="btn btn-secondary btn-sm">Done</summary>
                <form method="POST" action="{{ route('tasks.action', [$t, 'complete']) }}" class="inline-pop-body">
                    @csrf
                    <input type="text" name="note" class="input" maxlength="500" placeholder="Outcome (optional)" aria-label="Outcome">
                    <button type="submit" class="btn btn-primary btn-sm">Mark done</button>
                </form>
            </details>
        @endif
        @if ($canManage)
            <details class="inline-pop">
                <summary class="btn btn-ghost btn-sm" title="More"><x-icon name="sliders"/></summary>
                <div class="inline-pop-body stack-sm">
                    <form method="POST" action="{{ route('tasks.action', [$t, 'reassign']) }}" class="inline-actions">
                        @csrf
                        <select name="assignee_id" aria-label="Reassign to" class="input">
                            @foreach (\App\Models\User::where('is_active', true)->orderBy('first_name')->get(['id', 'first_name', 'last_name']) as $u)
                                <option value="{{ $u->id }}" @selected($t->assignee_id === $u->id)>{{ $u->first_name }} {{ $u->last_name }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="btn btn-secondary btn-sm">Reassign</button>
                    </form>
                    <form method="POST" action="{{ route('tasks.action', [$t, 'cancel']) }}" class="inline-actions">
                        @csrf
                        <input type="text" name="note" class="input" maxlength="500" placeholder="Why cancel?" required aria-label="Reason">
                        <button type="submit" class="btn btn-ghost-danger btn-sm">Cancel task</button>
                    </form>
                </div>
            </details>
        @endif
    </div>
@elseif ($t->completion_note)
    <span class="muted small">{{ \Illuminate\Support\Str::limit($t->completion_note, 60) }}</span>
@endif
