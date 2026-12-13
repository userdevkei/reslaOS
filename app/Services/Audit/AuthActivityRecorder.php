<?php

namespace App\Services\Audit;

use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Str;

/** Registered with Event::subscribe() in AppServiceProvider (kept out of app/Listeners to avoid double auto-discovery). */
class AuthActivityRecorder
{
    public function __construct(private Auditor $auditor) {}

    public function subscribe(Dispatcher $events): void
    {
        $events->listen(Login::class, [$this, 'onLogin']);
        $events->listen(Logout::class, [$this, 'onLogout']);
        $events->listen(Failed::class, [$this, 'onFailed']);
        $events->listen(Lockout::class, [$this, 'onLockout']);
        $events->listen(PasswordReset::class, [$this, 'onPasswordReset']);
    }

    public function onLogin(Login $event): void
    {
        $this->auditor->record('auth.login', 'Signed in', $event->user, meta: ['guard' => $event->guard, 'remember' => $event->remember], causer: $event->user);
    }

    public function onLogout(Logout $event): void
    {
        if ($event->user) {
            $this->auditor->record('auth.logout', 'Signed out', $event->user, meta: ['guard' => $event->guard], causer: $event->user);
        }
    }

    public function onFailed(Failed $event): void
    {
        $email = Str::lower((string) ($event->credentials['email'] ?? ''));
        $this->auditor->record('auth.failed', "Failed sign-in for {$email}", $event->user, meta: ['email' => $email, 'known_user' => $event->user !== null]);
    }

    public function onLockout(Lockout $event): void
    {
        $email = Str::lower((string) $event->request->input('email'));
        $this->auditor->record('auth.lockout', "Sign-in locked out for {$email}", null, meta: ['email' => $email]);
    }

    public function onPasswordReset(PasswordReset $event): void
    {
        $this->auditor->record('auth.password_reset', 'Password reset via email link', $event->user, causer: $event->user);
    }
}
