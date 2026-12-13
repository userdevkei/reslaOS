<?php

namespace App\Http\Controllers\Users;

use App\Http\Controllers\Controller;
use App\Http\Requests\Users\UserRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\Access\AccessService;
use App\Support\DataTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\View\View;

class UserController extends Controller
{
    public function __construct(private AccessService $access) {}

    public function index(): View
    {
        return view('users.index', ['roles' => Role::query()->orderBy('name')->get(['id', 'name'])]);
    }

    public function data(Request $request): JsonResponse
    {
        $query = User::query()->with('roles:id,name');

        match ($request->input('status', 'active')) {
            'inactive' => $query->where('is_active', false),
            'deleted'  => $query->onlyTrashed(),
            'all'      => $query->withTrashed(),
            default    => $query->where('is_active', true),
        };

        if ($roleId = $request->input('role')) {
            $query->whereHas('roles', fn (Builder $q) => $q->where('roles.id', $roleId));
        }

        $me = $request->user();

        return DataTable::respond($request, $query, [
            'name' => [
                'search' => ['first_name', 'middle_name', 'last_name', 'email'],
                'order'  => fn (Builder $q, string $dir) => $q->orderBy('first_name', $dir)->orderBy('last_name', $dir),
            ],
            'phone' => ['search' => ['phone'], 'order' => 'phone'],
            'roles' => [
                'search' => fn (Builder $w, string $like) => $w->orWhereHas('roles', fn (Builder $r) => $r->where('name', 'like', $like)),
            ],
            'status'     => ['order' => 'is_active'],
            'last_login' => ['order' => 'last_login_at'],
        ], fn (User $user) => [
            'name' => '<div class="user-cell"><span class="avatar">' . e($user->initials) . '</span><div><div class="strong">' . e($user->name)
                . ($user->is_platform_admin ? ' <span class="badge badge-info">Super admin</span>' : '')
                . '</div><div class="muted small">' . e($user->email) . '</div></div></div>',
            'phone'      => e($user->phone ?? '—'),
            'roles'      => $user->roles->isEmpty()
                ? '<span class="muted">—</span>'
                : $user->roles->map(fn (Role $r) => '<span class="badge">' . e($r->name) . '</span>')->implode(' '),
            'status'     => match (true) {
                $user->trashed()  => '<span class="badge badge-danger">Deleted</span>',
                $user->is_active  => '<span class="badge badge-success">Active</span>',
                default           => '<span class="badge">Inactive</span>',
            },
            'last_login' => e(local_datetime($user->last_login_at)),
            'actions'    => view('users.partials.actions', ['user' => $user, 'me' => $me])->render(),
        ], fn (Builder $q) => $q->orderBy('first_name')->orderBy('last_name'));
    }

    public function create(Request $request): View
    {
        $user = new User();
        $user->is_active = true;

        return $this->form($request, $user);
    }

    public function store(UserRequest $request): RedirectResponse
    {
        $actor  = $request->user();
        $data   = $request->validated();
        $invite = $request->boolean('send_invite');

        $user = DB::transaction(function () use ($request, $actor, $data, $invite) {
            $user = new User();
            $user->fill(Arr::only($data, ['first_name', 'middle_name', 'last_name', 'email', 'phone']));
            $user->password  = $invite ? Str::random(40) : $data['password'];   // invite: user sets their own via link
            $user->is_active = $request->boolean('is_active');
            if ($actor->is_platform_admin) {
                $user->is_platform_admin = $request->boolean('is_platform_admin');
            }
            $user->save();

            $this->access->syncUserRoles($user, $data['roles'] ?? [], $actor);
            $this->syncBranches($user, $data['branches'] ?? [], $actor);

            return $user;
        });

        $message = "User {$user->name} created.";
        if ($invite) {
            $message .= ' ' . $this->sendResetLinkTo($user);
        }

        return redirect()->route('users.index')->with('status', $message);
    }

    public function edit(Request $request, User $user): View
    {
        $this->guardTarget($request->user(), $user);

        return $this->form($request, $user);
    }

    public function update(UserRequest $request, User $user): RedirectResponse
    {
        $actor = $request->user();
        $this->guardTarget($actor, $user);

        $data      = $request->validated();
        $isSelf    = $actor->is($user);
        $wasActive = $user->is_active;

        DB::transaction(function () use ($request, $actor, $user, $data, $isSelf) {
            $user->fill(Arr::only($data, ['first_name', 'middle_name', 'last_name', 'email', 'phone']));

            if (filled($data['password'] ?? null)) {
                $user->password = $data['password'];
            }
            if (! $isSelf) { // nobody can lock themselves out
                $user->is_active = $request->boolean('is_active');
                if ($actor->is_platform_admin) {
                    $user->is_platform_admin = $request->boolean('is_platform_admin');
                }
            }
            $user->save();

            // Non-super users can't change their own roles (prevents self-escalation).
            if (! $isSelf || $actor->is_platform_admin) {
                $this->access->syncUserRoles($user, $data['roles'] ?? [], $actor);
                $this->syncBranches($user, $data['branches'] ?? [], $actor);
            }
        });

        if (! $isSelf && (($wasActive && ! $user->is_active) || filled($data['password'] ?? null))) {
            $this->endSessions($user); // deactivated or password reset by admin: sign out everywhere
        }

        return redirect()->route('users.edit', $user)->with('status', 'User saved.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $actor = $request->user();
        $this->guardTarget($actor, $user);

        if ($actor->is($user)) {
            return back()->with('error', 'You cannot delete your own account.');
        }
        if ($user->is_platform_admin && User::where('is_platform_admin', true)->whereKeyNot($user->getKey())->where('is_active', true)->doesntExist()) {
            return back()->with('error', 'This is the last active super admin and cannot be deleted.');
        }

        $user->delete();          // soft delete; Auditable logs it
        $this->endSessions($user);

        return redirect()->route('users.index')->with('status', "User {$user->name} deleted. You can restore them from Status: Deleted.");
    }

    public function restore(Request $request, User $user): RedirectResponse
    {
        $this->guardTarget($request->user(), $user);
        $user->restore();

        return redirect()->route('users.edit', $user)->with('status', "User {$user->name} restored.");
    }

    public function sendResetLink(Request $request, User $user): RedirectResponse
    {
        $this->guardTarget($request->user(), $user);

        return back()->with('status', $this->sendResetLinkTo($user));
    }

    /* ---------------- Excel / CSV ---------------- */

    public function template(Request $request, \App\Services\Users\UserSheet $sheet)
    {
        return \App\Support\SheetReader::download($sheet->template($request->user(), false), 'users-template.xlsx');
    }

    public function export(Request $request, \App\Services\Users\UserSheet $sheet)
    {
        return \App\Support\SheetReader::download($sheet->template($request->user(), true), 'users-' . today()->format('Ymd') . '.xlsx');
    }

    public function import(Request $request, \App\Services\Users\UserSheet $sheet): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:5120'], 'check_only' => ['nullable', 'boolean'], 'send_invites' => ['nullable', 'boolean']]);
        $r = $sheet->import($request->file('file'), $request->boolean('check_only'), $request->boolean('send_invites'), $request->user());
        $msg = ($r['check_only'] ? 'Check passed — nothing saved yet: ' : 'Users loaded: ') . "{$r['created']} new, {$r['updated']} changed" . ($r['check_only'] ? '.' : ", {$r['unchanged']} unchanged.");
        if (! $r['check_only'] && $request->boolean('send_invites')) {
            $msg .= " Set-password links emailed: {$r['invited']}." . ($r['invite_errors'] ? ' Could not email: ' . implode(', ', array_slice($r['invite_errors'], 0, 10)) . ' — use "Send reset link" on each.' : '');
        }

        return redirect()->route('users.index')->with('status', $msg . ($r['check_only'] ? ' Upload again without "Check only" to save.' : ''));
    }

    /* ------------------------------------------------------------------ */

    private function form(Request $request, User $user): View
    {
        $actor = $request->user();

        return view('users.form', [
            'user'          => $user,
            'roles'         => Role::query()->orderByDesc('is_system')->orderBy('name')->get(['id', 'name', 'is_system']),
            'assignable'    => $this->access->assignableRoleIds($actor),
            'selectedRoles' => old('roles', $user->exists ? $user->roles()->pluck('roles.id')->all() : []),
            'branchOptions' => \App\Models\Branch::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'selectedBranches' => old('branches', $user->exists ? \Illuminate\Support\Facades\DB::table('user_branches')->where('user_id', $user->id)->pluck('branch_id')->all() : []),
            'history'       => $user->exists && Gate::allows('audit.view') ? $user->audits()->limit(10)->get() : collect(),
        ]);
    }

    /** BR22: branches the user works in. Matters only for users without data.all_branches. */
    private function syncBranches(User $user, array $ids, User $actor): void
    {
        \App\Models\UserBranch::sync($user, $ids, $actor);
    }

    /** Only super admins may touch super admin accounts. */
    private function guardTarget(User $actor, User $target): void
    {
        abort_if($target->is_platform_admin && ! $actor->is_platform_admin, 403, 'Only a super admin can manage this account.');
    }

    private function sendResetLinkTo(User $user): string
    {
        $status = Password::sendResetLink(['email' => $user->email]);

        if ($status === Password::RESET_LINK_SENT) {
            audit('user.reset_link_sent', "Sent password reset link to {$user->email}", $user);
            return "A password link was emailed to {$user->email}.";
        }

        return 'The password email could not be sent: ' . __($status);
    }

    private function endSessions(User $user): void
    {
        DB::table('sessions')->where('user_id', $user->getKey())->delete();
    }
}
