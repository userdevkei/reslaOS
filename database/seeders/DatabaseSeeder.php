<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use App\Services\Access\AccessService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(AccessSeeder::class);
        $this->call(ReferenceDataSeeder::class);
        $this->call(SpecAttributeSeeder::class);

        $email    = env('ADMIN_EMAIL');
        $password = env('ADMIN_PASSWORD');

        if (! $email || ! $password) {
            $this->command->warn('Set ADMIN_EMAIL and ADMIN_PASSWORD in .env to seed the first administrator.');
            return;
        }

        $user = User::withTrashed()->firstOrNew(['email' => Str::lower($email)]);
        $user->forceFill([
            'first_name'        => env('ADMIN_FIRST_NAME', 'System'),
            'middle_name'       => env('ADMIN_MIDDLE_NAME') ?: null,
            'last_name'         => env('ADMIN_LAST_NAME', 'Administrator'),
            'password'          => $password,
            'is_active'         => true,
            'is_platform_admin' => true,
            'email_verified_at' => now(),
            'deleted_at'        => null,
        ])->save();

        if ($adminRole = Role::where('name', 'Administrator')->value('id')) {
            app(AccessService::class)->syncUserRoles($user, [$adminRole], $user);
        }

        $this->command->info("Administrator ready: {$user->name} <{$user->email}> ({$user->id})");
    }
}
