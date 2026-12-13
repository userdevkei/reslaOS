<?php

namespace App\Support\Scope;

use App\Models\BreakGlassSession;
use App\Models\User;
use App\Services\Access\AccessService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Who may see which branch's records, per request (BR22). Enforced in code because MySQL has no row-level security
 * (ADR-01): every branch-owned model applies BranchScope, so screens, DataTables, exports, route binding and search
 * all filter the same way, and a record from another branch answers 404 exactly like a missing one.
 *
 * null = no restriction (console, queue, platform admin, data.all_branches, active break-glass).
 */
class BranchContext
{
    private bool $resolved = false;
    private ?array $ids = null;
    private bool $suspended = false;

    public function visibleBranchIds(): ?array
    {
        if ($this->suspended || app()->runningInConsole() || ! Auth::hasUser()) {
            return null;
        }
        if (! $this->resolved) {
            $this->ids = $this->resolve(Auth::user());
            $this->resolved = true;
        }

        return $this->ids;
    }

    public function forUser(User $user): ?array
    {
        return $this->resolve($user);
    }

    /** System-level work inside a request (e.g. auto-allocation across branches) can run unscoped. */
    public function withoutScope(callable $fn): mixed
    {
        $was = $this->suspended;
        $this->suspended = true;
        try {
            return $fn();
        } finally {
            $this->suspended = $was;
        }
    }

    public function reset(): void
    {
        $this->resolved = false;
        $this->ids = null;
    }

    private function resolve(User $user): ?array
    {
        if ($user->is_platform_admin || app(AccessService::class)->allows($user, 'data.all_branches')) {
            return null;
        }
        if (BreakGlassSession::where('user_id', $user->id)->whereNull('ended_at')->where('expires_at', '>', now())->exists()) {
            return null;
        }

        return DB::table('user_branches')->where('user_id', $user->id)->pluck('branch_id')->all();
    }
}
