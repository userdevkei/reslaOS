<?php

namespace App\Http\Requests\Auth;

use App\Services\Audit\Auditor;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    private const MAX_ATTEMPTS = 5;
    private const DECAY_SECONDS = 60;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email'    => ['required', 'string', 'email', 'max:150'],
            'password' => ['required', 'string'],
        ];
    }

    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $credentials = [
            'email'    => Str::lower(trim((string) $this->input('email'))),
            'password' => (string) $this->input('password'),
        ];

        // Deactivated account with the correct password: refuse BEFORE logging in,
        // so the audit trail shows one "blocked" entry instead of a misleading login + logout.
        $provider = Auth::getProvider();
        $user     = $provider->retrieveByCredentials(['email' => $credentials['email']]);
        if ($user && ! $user->is_active && $provider->validateCredentials($user, $credentials)) {
            RateLimiter::hit($this->throttleKey(), self::DECAY_SECONDS);
            app(Auditor::class)->record('auth.blocked', 'Blocked sign-in: account deactivated', $user, causer: $user);
            throw ValidationException::withMessages(['email' => 'This account has been deactivated. Contact your administrator.']);
        }

        if (! Auth::attempt($credentials, $this->boolean('remember'))) {
            RateLimiter::hit($this->throttleKey(), self::DECAY_SECONDS);
            throw ValidationException::withMessages(['email' => 'These credentials do not match our records.']);
        }

        if (! Auth::user()->is_active) {
            Auth::guard('web')->logout();
            RateLimiter::hit($this->throttleKey(), self::DECAY_SECONDS);
            throw ValidationException::withMessages(['email' => 'This account has been deactivated. Contact your administrator.']);
        }

        RateLimiter::clear($this->throttleKey());
    }

    private function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), self::MAX_ATTEMPTS)) {
            return;
        }

        event(new Lockout($this));
        $minutes = (int) ceil(RateLimiter::availableIn($this->throttleKey()) / 60);

        throw ValidationException::withMessages([
            'email' => "Too many sign-in attempts. Try again in {$minutes} minute(s).",
        ]);
    }

    private function throttleKey(): string
    {
        return Str::transliterate(Str::lower((string) $this->input('email')) . '|' . $this->ip());
    }
}
