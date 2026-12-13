<?php

namespace App\Support;

use App\Models\User;
use RuntimeException;

/** Actor for scheduled/system transitions (expiry, auto-completion): the first active super admin. */
class SystemUser
{
    private static ?User $user = null;

    public static function get(): User
    {
        return self::$user ??= User::where('is_platform_admin', true)->where('is_active', true)->orderBy('created_at')->first()
            ?? throw new RuntimeException('No active super admin to act as the system user.');
    }
}
