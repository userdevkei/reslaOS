<?php

namespace App\Http\Requests\Users;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route middleware (can:users.create / can:users.update) authorises
    }

    public function rules(): array
    {
        /** @var User|null $user */
        $user     = $this->route('user');
        $creating = $user === null;

        return [
            'first_name'        => ['required', 'string', 'max:60'],
            'middle_name'       => ['nullable', 'string', 'max:60'],
            'last_name'         => ['required', 'string', 'max:60'],
            'email'             => ['required', 'email', 'max:150', function (string $attribute, mixed $value, \Closure $fail) use ($user) {
                // Unique across deleted users too: the DB index is global and history must stay unambiguous.
                $existing = User::withTrashed()
                    ->where('email', Str::lower(trim((string) $value)))
                    ->when($user, fn ($q) => $q->whereKeyNot($user->getKey()))
                    ->first();

                if ($existing) {
                    $fail($existing->trashed()
                        ? 'This email belongs to a deleted user. Restore that user instead (Users → Status: Deleted).'
                        : 'This email is already used by another user.');
                }
            }],
            'phone'             => ['nullable', 'regex:/^\+?[0-9 ]{7,20}$/'],
            'roles'             => ['nullable', 'array'],
            'roles.*'           => ['string', Rule::exists('roles', 'id')],
            'branches'          => ['nullable', 'array'],
            'branches.*'        => ['string', Rule::exists('branches', 'id')],
            'is_active'         => ['nullable', 'boolean'],
            'is_platform_admin' => ['nullable', 'boolean'],
            'send_invite'       => ['nullable', 'boolean'],
            'password'          => $creating
                ? ['exclude_if:send_invite,1', 'required', 'confirmed', Password::defaults()]
                : ['nullable', 'confirmed', Password::defaults()],
        ];
    }

    public function messages(): array
    {
        return ['phone.regex' => 'Use digits only, optionally starting with +, e.g. +254 712 345 678.'];
    }
}
