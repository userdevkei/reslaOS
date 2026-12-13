<?php

namespace App\Support;

use App\Models\Task;
use App\Models\UserNotification;
use App\Services\Access\AccessService;
use Illuminate\Support\Collection;

/** Counts for the sidebar/topbar badges, computed once per request. */
class NavCounts
{
    private static array $memo = [];

    public function tasks(): int
    {
        return self::$memo['tasks'] ??= ($user = auth()->user())
            ? Task::query()->open()->visibleTo($user, app(AccessService::class)->heldKeys($user))->count()
            : 0;
    }

    public function unread(): int
    {
        return self::$memo['unread'] ??= auth()->id() ? UserNotification::where('user_id', auth()->id())->whereNull('read_at')->count() : 0;
    }

    public function latest(int $n = 8): Collection
    {
        return self::$memo['latest'] ??= auth()->id()
            ? UserNotification::where('user_id', auth()->id())->orderByDesc('created_at')->limit($n)->get()
            : collect();
    }

    /** Unread customer conversations: mine + unassigned. */
    public function conversations(): int
    {
        return self::$memo['conversations'] ??= ($id = auth()->id())
            ? \App\Models\Conversation::where('unread', '>', 0)->where(fn ($q) => $q->where('assigned_to', $id)->orWhereNull('assigned_to'))->count()
            : 0;
    }
}
