<?php

namespace App\Services\Access;

use App\Models\AccessReview;
use App\Models\Role;
use App\Models\User;
use App\Services\Workflow\Flow;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * NF-04 periodic access review: every active user's roles, branches, last login and segregation-of-duties conflicts,
 * signed off by a reviewer (never for their own account) at least every config('sod.review_every_days').
 */
class AccessReviewService
{
    public function __construct(private AccessService $access) {}

    /** @return array<int, array{0:string,1:string,2:string,3:string}> conflicts present in a set of permission keys */
    public function conflicts(array $keys): array
    {
        $keys = array_flip($keys);

        return array_values(array_filter(config('sod.conflicts', []), fn ($c) => isset($keys[$c[0]], $keys[$c[1]])));
    }

    public function roleConflicts(Role $role): array
    {
        return $this->conflicts($role->permissions()->pluck('key')->all());
    }

    /** One row per active user, for the review page. */
    public function rows(): Collection
    {
        $last = AccessReview::query()->selectRaw('user_id, MAX(reviewed_at) as at')->groupBy('user_id')->pluck('at', 'user_id');
        $every = (int) config('sod.review_every_days', 90);
        $dormant = now()->subDays((int) config('sod.dormant_days', 60));

        return User::with(['roles:id,name', 'branches:id,name'])->where('is_active', true)->where('is_platform_admin', false)->orderBy('first_name')->get()
            ->map(function (User $u) use ($last, $every, $dormant) {
                $at = isset($last[$u->id]) ? \Illuminate\Support\Carbon::parse($last[$u->id]) : null;

                return [
                    'user' => $u, 'conflicts' => $this->conflicts(array_keys($this->grantsWithoutBreakGlass($u))),
                    'last_review' => $at, 'due' => ! $at || $at->lt(now()->subDays($every)),
                    'dormant' => ! $u->last_login_at || $u->last_login_at->lt($dormant),
                ];
            });
    }

    public function review(User $user, string $outcome, ?string $note, User $by): AccessReview
    {
        if ($user->id === $by->id) {
            throw ValidationException::withMessages(['outcome' => 'You cannot review your own access.']);
        }
        $grants = $this->grantsWithoutBreakGlass($user);
        $conflicts = $this->conflicts(array_keys($grants));
        if ($outcome === 'keep' && collect($conflicts)->contains(fn ($c) => $c[2] === 'high') && blank($note)) {
            throw ValidationException::withMessages(['note' => 'This user has a high-risk duty conflict — record why it is accepted (e.g. small branch, compensating check).']);
        }
        $user->loadMissing(['roles:id,name', 'branches:id,name']);
        $r = AccessReview::create([
            'user_id' => $user->id, 'outcome' => $outcome, 'note' => $note ? mb_substr($note, 0, 500) : null,
            'snapshot' => ['roles' => $user->roles->pluck('name')->all(), 'branches' => $user->branches->pluck('name')->all(),
                           'permissions' => array_keys($grants), 'conflicts' => array_map(fn ($c) => "{$c[0]} + {$c[1]} ({$c[2]})", $conflicts),
                           'last_login_at' => $user->last_login_at?->toIso8601String()],
            'reviewed_by' => $by->id, 'reviewed_at' => now(),
        ]);
        audit('access.reviewed', "Access of {$user->name} reviewed: " . (AccessReview::OUTCOMES[$outcome] ?? $outcome) . ($note ? " — {$note}" : ''), $user, [], [],
            ['outcome' => $outcome, 'conflicts' => count($conflicts), 'review_id' => $r->id]);
        Flow::done($user, 'access_review', 'done', $by);
        if ($outcome !== 'keep') {
            Flow::task(['type' => 'access_change', 'title' => "Change access for {$user->name}: " . AccessReview::OUTCOMES[$outcome], 'body' => $note,
                'subject' => $user, 'url' => route('users.edit', $user), 'assignee_permission' => 'users.update', 'priority' => 'high'], $by);
        }

        return $r;
    }

    /** Scheduled: one task for reviewers when users are due (or overdue) for their periodic review. */
    public function remindDue(): int
    {
        $due = $this->rows()->where('due', true);
        if ($due->isEmpty()) {
            return 0;
        }
        Flow::task(['type' => 'access_review_due', 'unique' => true, 'priority' => $due->contains(fn ($r) => $r['conflicts']) ? 'high' : 'normal',
            'title' => "Access review: {$due->count()} user(s) due", 'body' => $due->take(20)->map(fn ($r) => $r['user']->name . ($r['conflicts'] ? ' — ' . count($r['conflicts']) . ' conflict(s)' : ''))->implode("\n"),
            'url' => route('access.reviews.index'), 'assignee_permission' => 'access.review', 'due_hours' => 72], \App\Support\SystemUser::get());

        return $due->count();
    }

    private function grantsWithoutBreakGlass(User $u): array
    {
        return $this->access->roleGrants($u);
    }
}
