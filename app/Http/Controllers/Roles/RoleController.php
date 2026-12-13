<?php

namespace App\Http\Controllers\Roles;

use App\Http\Controllers\Controller;
use App\Http\Requests\Roles\RoleRequest;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use App\Services\Access\AccessService;
use App\Services\Access\PermissionRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class RoleController extends Controller
{
    public function __construct(private AccessService $access, private PermissionRegistry $registry) {}

    public function index(): View
    {
        return view('roles.index', [
            'roles' => Role::query()->withCount(['permissions', 'users'])->orderByDesc('is_system')->orderBy('name')->get(),
        ]);
    }

    public function create(Request $request): View
    {
        $role = new Role();
        $selected = [];

        if ($from = Role::with('permissions:id,key')->find($request->query('from'))) {
            $role->name        = 'Copy of ' . $from->name;
            $role->description = $from->description;
            $selected          = $from->permissions->pluck('key')->all();
        }

        return $this->form($request->user(), $role, $selected);
    }

    public function store(RoleRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $role = DB::transaction(function () use ($data, $request) {
            $role = new Role(['name' => $data['name'], 'description' => $data['description'] ?? null]);
            $role->created_by = $request->user()->getKey();
            $role->save();

            $this->access->syncRolePermissions($role, $data['permissions'] ?? [], $request->user());
            $this->access->syncRoleLimits($role, $data['limits'] ?? [], $request->user());

            return $role;
        });

        return redirect()->route('roles.edit', $role)->with('status', "Role {$role->name} created.");
    }

    public function edit(Request $request, Role $role): View
    {
        return $this->form($request->user(), $role, $role->permissions()->pluck('permissions.key')->all());
    }

    public function update(RoleRequest $request, Role $role): RedirectResponse
    {
        $actor = $request->user();

        if ($reason = $this->lockedReason($actor, $role)) {
            return back()->with('error', $reason);
        }

        $data = $request->validated();

        DB::transaction(function () use ($role, $data, $actor) {
            $role->fill(['name' => $data['name'], 'description' => $data['description'] ?? null]);
            $role->updated_by = $actor->getKey();
            $role->save();

            $this->access->syncRolePermissions($role, $data['permissions'] ?? [], $actor);
            $this->access->syncRoleLimits($role, $data['limits'] ?? [], $actor);
        });

        return redirect()->route('roles.edit', $role)->with('status', 'Role saved.');
    }

    public function destroy(Request $request, Role $role): RedirectResponse
    {
        if ($role->is_system) {
            return back()->with('error', 'System roles cannot be deleted.');
        }

        // Counts deleted users too: their assignments are kept for history and block deletion at DB level.
        $assigned = UserRole::where('role_id', $role->getKey())->count();
        if ($assigned > 0) {
            return back()->with('error', "Role {$role->name} is assigned to {$assigned} user(s), including deleted ones. Remove it from them first.");
        }

        $role->delete();

        return redirect()->route('roles.index')->with('status', "Role {$role->name} deleted.");
    }

    /* ------------------------------------------------------------------ */

    private function form(User $actor, Role $role, array $selected): View
    {
        return view('roles.form', [
            'role'        => $role,
            'permissions' => $this->registry->available(),
            'selected'    => old('permissions', $selected),
            'held'        => $this->access->heldKeys($actor),
            'limits'      => old('limits', $role->exists ? $this->access->roleLimits($role) : []),
            'locked'      => $role->exists ? $this->lockedReason($actor, $role) : (Gate::denies('roles.create') ? 'You cannot create roles.' : null),
            'conflicts'   => app(\App\Services\Access\AccessReviewService::class)->conflicts(old('permissions', $selected)),   // NF-04
            'sod'         => config('sod.conflicts', []),
        ]);
    }

    /** Why the actor can't edit this role (null = editable). */
    private function lockedReason(User $actor, Role $role): ?string
    {
        if ($role->is_system) {
            return 'System roles are fixed. Clone this role to create an editable copy.';
        }
        if (Gate::forUser($actor)->denies('roles.update')) {
            return 'You can view this role but not change it.';
        }
        if (! $actor->is_platform_admin && UserRole::where('role_id', $role->getKey())->where('user_id', $actor->getKey())->exists()) {
            return 'You hold this role yourself, so another administrator must change it.';
        }

        return null;
    }
}
