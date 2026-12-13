<?php

namespace App\Services\Users;

use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use App\Models\UserBranch;
use App\Services\Access\AccessService;
use App\Support\SheetReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * Users ⇄ Excel/CSV. One row per person, keyed by email: new emails create users, existing emails update them.
 * Roles and branches are matched by name (branches also by code); only roles the importer may assign are applied,
 * as on the user form. The whole file is rejected if any row is wrong; "check only" validates without saving.
 */
class UserSheet
{
    public const HEADERS = ['first_name', 'middle_name', 'last_name', 'email', 'phone', 'roles', 'branches', 'active', 'password'];
    private const MAX_ROWS = 1000;

    public function __construct(private AccessService $access) {}

    public function template(User $actor, bool $withUsers): Spreadsheet
    {
        [$book, $sheet] = SheetReader::book('Users', self::HEADERS, [4]);
        $r = 2;
        if ($withUsers) {
            $branches = DB::table('user_branches')->join('branches', 'branches.id', '=', 'user_branches.branch_id')->get(['user_id', 'branches.code'])->groupBy('user_id');
            foreach (User::with('roles:id,name')->orderBy('first_name')->orderBy('last_name')->get() as $u) {
                $sheet->fromArray([[$u->first_name, $u->middle_name, $u->last_name, $u->email, $u->phone, $u->roles->pluck('name')->implode(', '),
                    ($branches[$u->id] ?? collect())->pluck('code')->implode(', '), $u->is_active ? 'yes' : 'no', '']], null, 'A' . $r++, true);
            }
        }
        SheetReader::finish($sheet, count(self::HEADERS), [0, 1, 2, 3, 4, 5, 6, 7, 8]);
        SheetReader::dropdown($book, $sheet, 'H', max($r + 500, 600), ['yes', 'no'], 'yesno');
        $assignable = Role::whereIn('id', $this->access->assignableRoleIds($actor))->orderBy('name')->pluck('name');
        SheetReader::reference($book, [
            'How to fill' => [
                ['first_name, last_name, email', 'Required. Email is the key: an existing email updates that user, a new one creates a user.'],
                ['middle_name, phone', 'Optional. Phone like +254712345678.'],
                ['roles', 'Role names separated by commas, exactly as listed below. Blank = leave an existing user\'s roles unchanged (new users get none).'],
                ['branches', 'Branch codes (or names) separated by commas. Blank = leave unchanged (new users get none: they see company-wide records only, unless a role grants every branch).'],
                ['active', 'yes / no. Blank = yes for new users, unchanged for existing ones.'],
                ['password', 'Optional, new users only, at least 8 characters. Leave blank to email a set-password link (tick "Email set-password links" on upload). Never stored in the file you download.'],
            ],
            'Roles you may assign' => $assignable->map(fn ($n) => [$n])->all(),
            'Branches (code — name)' => Branch::where('is_active', true)->orderBy('code')->get(['code', 'name'])->map(fn ($b) => [$b->code, $b->name])->all(),
        ]);

        return $book;
    }

    /** @return array{created: int, updated: int, unchanged: int, invited: int, invite_errors: array, check_only: bool} */
    public function import(UploadedFile $file, bool $checkOnly, bool $sendInvites, User $actor): array
    {
        $rows = SheetReader::rows($file, ['first_name', 'last_name', 'email'], self::MAX_ROWS);
        $roleByName = Role::pluck('id', 'name')->mapWithKeys(fn ($id, $n) => [mb_strtolower($n) => $id]);
        $assignable = $this->access->assignableRoleIds($actor);
        $branches = Branch::where('is_active', true)->get(['id', 'code', 'name']);
        $branchKey = $branches->mapWithKeys(fn ($b) => [mb_strtolower($b->code) => $b->id])->union($branches->mapWithKeys(fn ($b) => [mb_strtolower($b->name) => $b->id]));
        $existing = User::withTrashed()->whereIn('email', collect($rows)->pluck('email')->filter()->map(fn ($e) => Str::lower(trim($e))))->get()->keyBy('email');

        $errors = [];
        $plan = [];
        $seen = [];
        foreach ($rows as $r => $row) {
            $email = Str::lower(trim((string) $row['email']));
            $v = Validator::make(['first_name' => $row['first_name'], 'middle_name' => $row['middle_name'] ?? null, 'last_name' => $row['last_name'], 'email' => $email,
                'phone' => $row['phone'] ?? null, 'password' => $row['password'] ?? null], [
                'first_name' => ['required', 'string', 'max:60'], 'middle_name' => ['nullable', 'string', 'max:60'], 'last_name' => ['required', 'string', 'max:60'],
                'email' => ['required', 'email', 'max:150'], 'phone' => ['nullable', 'regex:/^\+?[0-9 ]{7,20}$/'], 'password' => ['nullable', 'string', PasswordRule::defaults()]]);
            $rowErr = $v->errors()->all();
            if (isset($seen[$email])) {
                $rowErr[] = "email repeats row {$seen[$email]}";
            }
            $seen[$email] = $r;
            $user = $existing[$email] ?? null;
            if ($user?->trashed()) {
                $rowErr[] = 'this email belongs to a deleted user — restore it under Users first';
            } elseif ($user && $user->is_platform_admin && ! $actor->is_platform_admin) {
                $rowErr[] = 'super admin accounts can only be changed by a super admin';
            } elseif ($user && $user->id === $actor->id) {
                $rowErr[] = 'your own account cannot be changed by import';
            }
            if ($user && filled($row['password'] ?? null)) {
                $rowErr[] = 'password is for new users only — use "Send reset link" for existing users';
            }
            $roles = null;
            if (filled($row['roles'] ?? null)) {
                $roles = [];
                foreach (array_filter(array_map('trim', explode(',', $row['roles']))) as $name) {
                    $id = $roleByName[mb_strtolower($name)] ?? null;
                    if (! $id) {
                        $rowErr[] = "role \"{$name}\" does not exist";
                    } elseif (! in_array($id, $assignable, true)) {
                        $rowErr[] = "you may not assign role \"{$name}\"";
                    } else {
                        $roles[] = $id;
                    }
                }
            }
            $branchIds = null;
            if (filled($row['branches'] ?? null)) {
                $branchIds = [];
                foreach (array_filter(array_map('trim', explode(',', $row['branches']))) as $b) {
                    $id = $branchKey[mb_strtolower($b)] ?? null;
                    if ($id) {
                        $branchIds[] = $id;
                    } else {
                        $rowErr[] = "branch \"{$b}\" not found (use the code)";
                    }
                }
            }
            $flag = mb_strtolower(trim((string) ($row['active'] ?? '')));
            $active = match (true) {
                $flag === '' => null,
                in_array($flag, ['yes', 'y', '1', 'true', 'active'], true) => true,
                in_array($flag, ['no', 'n', '0', 'false', 'inactive'], true) => false,
                default => null,
            };
            if ($flag !== '' && $active === null) {
                $rowErr[] = 'active must be yes or no';
            }
            if ($rowErr) {
                $errors[] = "Row {$r}: " . implode('; ', $rowErr) . '.';
                continue;
            }
            $plan[] = compact('row', 'email', 'user', 'roles', 'branchIds', 'active');
        }
        if ($errors) {
            throw ValidationException::withMessages(['file' => array_slice($errors, 0, 50)]);
        }
        if (! $plan) {
            throw ValidationException::withMessages(['file' => 'The file has no user rows.']);
        }

        $counts = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'invited' => 0, 'invite_errors' => [], 'check_only' => $checkOnly];
        if ($checkOnly) {
            foreach ($plan as $p) {
                $p['user'] ? $counts['updated']++ : $counts['created']++;
            }

            return $counts;
        }

        $toInvite = [];
        DB::transaction(function () use ($plan, $actor, &$counts, &$toInvite) {
            foreach ($plan as $p) {
                $row = $p['row'];
                $u = $p['user'] ?? new User();
                $isNew = ! $u->exists;
                $u->fill(['first_name' => trim($row['first_name']), 'middle_name' => filled($row['middle_name'] ?? null) ? trim($row['middle_name']) : null,
                    'last_name' => trim($row['last_name']), 'email' => $p['email'], 'phone' => filled($row['phone'] ?? null) ? trim($row['phone']) : ($isNew ? null : $u->phone)]);
                if ($isNew) {
                    $u->password = filled($row['password'] ?? null) ? $row['password'] : Str::random(40);
                    $u->is_active = $p['active'] ?? true;
                } elseif ($p['active'] !== null) {
                    $u->is_active = $p['active'];
                }
                $dirty = $u->isDirty();
                $u->save();
                $changed = $dirty;
                if ($p['roles'] !== null) {
                    $before = $u->roles()->pluck('roles.id')->sort()->values()->all();
                    $this->access->syncUserRoles($u, $p['roles'], $actor);
                    $changed = $changed || $before !== $u->roles()->pluck('roles.id')->sort()->values()->all();
                }
                if ($p['branchIds'] !== null) {
                    $changed = UserBranch::sync($u, $p['branchIds'], $actor) || $changed;
                }
                if ($isNew) {
                    $counts['created']++;
                    audit('user.created', "User {$u->email} created by import", $u);
                    if (! filled($row['password'] ?? null)) {
                        $toInvite[] = $u;
                    }
                } else {
                    $changed ? $counts['updated']++ : $counts['unchanged']++;
                }
            }
            audit('user.imported', "Users imported: {$counts['created']} new, {$counts['updated']} changed, {$counts['unchanged']} unchanged", null);
        });

        if ($sendInvites) {
            foreach ($toInvite as $u) {
                try {
                    if (Password::sendResetLink(['email' => $u->email]) === Password::RESET_LINK_SENT) {
                        $counts['invited']++;
                    } else {
                        $counts['invite_errors'][] = $u->email;
                    }
                } catch (\Throwable $e) {
                    report($e);
                    $counts['invite_errors'][] = $u->email;
                }
            }
        }

        return $counts;
    }
}
