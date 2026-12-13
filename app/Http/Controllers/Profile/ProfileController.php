<?php

namespace App\Http\Controllers\Profile;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Access\AccessService;
use App\Services\Access\PermissionRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The signed-in user's own account: details, password, sessions, access and activity.
 * No permission needed — everyone can manage themselves. Roles, status and admin flag are NOT editable here.
 */
class ProfileController extends Controller
{
    public const TABS = ['details' => ['Details', 'users'], 'security' => ['Password & sessions', 'lock'], 'access' => ['My access', 'key'], 'activity' => ['My activity', 'activity']];

    public function show(Request $request, AccessService $access, PermissionRegistry $registry): View
    {
        $tab = (string) ($request->route('tab') ?? 'details');
        abort_unless(array_key_exists($tab, self::TABS), 404);

        /** @var User $user */
        $user = $request->user()->load('roles:id,name,description');

        $view = ['user' => $user, 'tab' => $tab, 'tabs' => self::TABS];

        $view += match ($tab) {
            'security' => ['sessions' => $this->sessions($request), 'sessionsSupported' => config('session.driver') === 'database'],
            'access'   => ['groups' => $this->accessGroups($user, $access, $registry)],
            'activity' => ['activity' => AuditLog::where('causer_id', $user->id)->orderByDesc('seq')->limit(200)->get()],
            default    => [],
        };

        return view('profile.show', $view);
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'first_name'  => ['required', 'string', 'max:60'],
            'middle_name' => ['nullable', 'string', 'max:60'],
            'last_name'   => ['required', 'string', 'max:60'],
            'phone'       => ['nullable', 'regex:/^\+?[0-9 ]{7,20}$/'],
            'email'       => ['required', 'email', 'max:150'],
            'current_password_for_email' => ['nullable', 'string'],
        ], ['phone.regex' => 'Use digits only, optionally starting with +, e.g. +254 712 345 678.']);

        $email = Str::lower(trim($data['email']));
        if ($email !== $user->email) {
            // Changing the sign-in email needs the password (stops someone at an unlocked screen taking over the account).
            if (! Hash::check((string) ($data['current_password_for_email'] ?? ''), $user->password)) {
                throw ValidationException::withMessages(['current_password_for_email' => 'Enter your current password to change your email.']);
            }
            if (User::withTrashed()->where('email', $email)->whereKeyNot($user->id)->exists()) {
                throw ValidationException::withMessages(['email' => 'This email is already used by another account.']);
            }
        }

        $user->fill([
            'first_name'  => $data['first_name'],
            'middle_name' => $data['middle_name'] ?? null,
            'last_name'   => $data['last_name'],
            'phone'       => $data['phone'] ?? null,
            'email'       => $email,
        ]);
        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }
        $user->save();

        return redirect()->route('profile.show')->with('status', 'Profile saved.');
    }

    public function password(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
            'password'         => ['required', 'confirmed', Password::defaults(), 'different:current_password'],
        ], [
            'current_password.current_password' => 'Your current password is not correct.',
            'password.different'                => 'Choose a password different from your current one.',
        ]);

        /** @var User $user */
        $user = $request->user();
        $user->forceFill(['password' => $request->input('password')])->save();

        // Other devices are signed out; this one stays signed in with a fresh session id.
        Auth::logoutOtherDevices($request->input('password'));
        $this->deleteOtherSessions($request);
        $request->session()->regenerate();

        audit('profile.password_changed', "{$user->name} changed their password", $user);

        return redirect()->route('profile.show', 'security')->with('status', 'Password changed. Other devices have been signed out.');
    }

    /** Sign out every other session (needs the password: proves it's really the owner). */
    public function logoutOthers(Request $request): RedirectResponse
    {
        $request->validate(['session_password' => ['required', 'current_password']], [
            'session_password.required'         => 'Enter your password to confirm.',
            'session_password.current_password' => 'Your password is not correct.',
        ]);

        Auth::logoutOtherDevices($request->input('session_password'));
        $count = $this->deleteOtherSessions($request);

        audit('profile.sessions_revoked', "{$request->user()->name} signed out {$count} other " . Str::plural('session', $count), $request->user());

        return redirect()->route('profile.show', 'security')->with('status', $count ? "Signed out of {$count} other " . Str::plural('session', $count) . '.' : 'No other sessions were active.');
    }

    /* ------------------------------------------------------------------ */

    private function sessions(Request $request): array
    {
        if (config('session.driver') !== 'database') {
            return [];
        }

        return DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
            ->where('user_id', $request->user()->id)
            ->orderByDesc('last_activity')
            ->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(fn ($s) => [
                'current'  => $s->id === $request->session()->getId(),
                'ip'       => $s->ip_address,
                'device'   => self::describeAgent((string) $s->user_agent),
                'last'     => \Illuminate\Support\Carbon::createFromTimestamp($s->last_activity),
            ])->all();
    }

    private function deleteOtherSessions(Request $request): int
    {
        if (config('session.driver') !== 'database') {
            return 0;
        }

        return DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
            ->where('user_id', $request->user()->id)
            ->where('id', '!=', $request->session()->getId())
            ->delete();
    }

    /** Groups → permissions the user holds (from all roles). */
    private function accessGroups(User $user, AccessService $access, PermissionRegistry $registry): array
    {
        $held = array_flip($access->heldKeys($user));
        $out  = [];

        foreach ($registry->groups() as $key => $group) {
            $items = [];
            foreach ($group['permissions'] ?? [] as $perm => $def) {
                if (isset($held[$perm])) {
                    $items[$perm] = is_array($def) ? ($def['label'] ?? $perm) : $def;
                }
            }
            if ($items) {
                $out[$key] = ['label' => $group['label'] ?? $key, 'permissions' => $items];
            }
        }

        return $out;
    }

    /** "Chrome on Windows" from a user-agent string (no external package). */
    public static function describeAgent(string $ua): string
    {
        $browser = match (true) {
            str_contains($ua, 'Edg/')                                     => 'Edge',
            str_contains($ua, 'OPR/') || str_contains($ua, 'Opera')       => 'Opera',
            str_contains($ua, 'Firefox/')                                 => 'Firefox',
            str_contains($ua, 'Chrome/')                                  => 'Chrome',
            str_contains($ua, 'Safari/')                                  => 'Safari',
            default                                                       => 'Browser',
        };
        $os = match (true) {
            str_contains($ua, 'Windows')                                  => 'Windows',
            str_contains($ua, 'Android')                                  => 'Android',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad')      => 'iOS',
            str_contains($ua, 'Mac OS X')                                 => 'macOS',
            str_contains($ua, 'Linux')                                    => 'Linux',
            default                                                       => 'unknown device',
        };

        return "{$browser} on {$os}";
    }
}
