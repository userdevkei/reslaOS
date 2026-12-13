<?php

namespace App\Services\Workflow;

use App\Mail\SystemNotification;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Support\Facades\Mail;

/** In-app notifications (bell) and, when asked, the same message by email (queued). */
class Notifier
{
    /** @param User|iterable<User> $users */
    public function send(User|iterable $users, string $title, ?string $body = null, ?string $url = null, string $level = 'info', bool $email = false, string $type = 'info'): int
    {
        $users = $users instanceof User ? [$users] : $users;
        $sent  = 0;
        $seen  = [];

        $path = app_path_url($url);                         // in-app bell: path, works on any host
        $absolute = $path && str_starts_with($path, '/') ? url($path) : $url;   // email: needs a full link (uses APP_URL)

        foreach ($users as $user) {
            if (! $user || isset($seen[$user->id]) || ! $user->is_active) {
                continue;
            }
            $seen[$user->id] = true;

            UserNotification::create([
                'user_id' => $user->id, 'type' => $type, 'level' => $level,
                'title' => mb_substr($title, 0, 190), 'body' => $body ? mb_substr($body, 0, 1000) : null, 'url' => $path,
            ]);

            if ($email && $user->email && config('workflows.email_notifications', true)) {
                try {
                    Mail::to($user->email)->queue(new SystemNotification($title, $body, $absolute, $level, $user->first_name));
                } catch (\Throwable $e) {
                    report($e); // never let a mail problem break the business action
                }
            }
            $sent++;
        }

        return $sent;
    }
}
