<?php

namespace App\Services\Workflow;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Thin hooks for modules that keep their own status logic (LPOs, stock documents, supersession links):
 * they still get FND-03 tasks with SLAs/escalation, outbox events and notifications without a rewrite.
 */
class Flow
{
    public static function task(array $data, ?User $by = null): void
    {
        app(TaskService::class)->open($data, $by);
    }

    public static function done(Model $subject, ?string $type = null, string $status = 'done', ?User $by = null, ?string $note = null): void
    {
        app(TaskService::class)->closeFor($subject, $type, $status, $by, $note);
    }

    public static function event(string $event, ?Model $subject = null, array $payload = []): void
    {
        app(EventBus::class)->record($event, $subject, $payload);
    }

    public static function notify(?string $userId, string $title, ?string $body = null, ?string $url = null, string $level = 'info', bool $email = true): void
    {
        if ($userId && $userId !== auth()->id() && $user = User::find($userId)) {
            app(Notifier::class)->send($user, $title, $body, $url, $level, $email, 'workflow');
        }
    }
}
