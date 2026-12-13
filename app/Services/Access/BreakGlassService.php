<?php

namespace App\Services\Access;

use App\Models\BreakGlassSession;
use App\Models\User;
use App\Services\Workflow\Flow;
use App\Support\WorkingDays;
use Illuminate\Validation\ValidationException;

/**
 * X-05 break-glass. A holder of access.break_glass opens a session with a reason (and incident reference); for its
 * life they hold every permission and every branch, every audit entry carries the session id, and holders of
 * access.review get a task to review it within one working day. Sessions cannot be extended, only reopened.
 */
class BreakGlassService
{
    public function start(User $user, string $reason, ?string $reference, int $minutes): BreakGlassSession
    {
        $max = (int) config('access.break_glass_max_minutes', 240);
        if ($minutes < 15 || $minutes > $max) {
            throw ValidationException::withMessages(['minutes' => "Between 15 and {$max} minutes."]);
        }
        if (app(AccessService::class)->breakGlass($user)) {
            throw ValidationException::withMessages(['reason' => 'You already have an active emergency session.']);
        }
        $expires = now()->addMinutes($minutes);
        $s = BreakGlassSession::create(['user_id' => $user->id, 'reason' => $reason, 'reference' => $reference, 'started_at' => now(), 'expires_at' => $expires,
            'review_due_at' => WorkingDays::nextEndOfDay($expires)]);   // X-05: reviewed by the end of the next working day
        $user->increment('access_version');
        audit('break_glass.started', "{$user->name} started emergency access for {$minutes} min: {$reason}", $s, [], ['expires_at' => $s->expires_at->toDateTimeString()], ['reference' => $reference]);
        Flow::task(['type' => 'access.break_glass_review', 'title' => "Review emergency access by {$user->name}", 'body' => $reason . ($reference ? " ({$reference})" : ''),
            'subject' => $s, 'url' => route('access.break-glass.index'), 'assignee_permission' => 'access.review', 'priority' => 'high', 'due_at' => $s->review_due_at], $user);

        return $s;
    }

    public function end(BreakGlassSession $s, User $by): void
    {
        if ($s->ended_at) {
            return;
        }
        $s->forceFill(['ended_at' => now(), 'review_due_at' => WorkingDays::nextEndOfDay(now())])->save();   // ended early → due from the end
        $s->user?->increment('access_version');
        audit('break_glass.ended', "Emergency access by {$s->user?->name} ended by {$by->name} after {$s->actions} audited action(s)", $s);
    }

    public function review(BreakGlassSession $s, string $outcome, ?string $note, User $by): void
    {
        if ($s->user_id === $by->id) {
            throw ValidationException::withMessages(['outcome' => 'You cannot review your own emergency access.']);
        }
        if ($s->isActive()) {
            $this->end($s, $by);
        }
        $s->forceFill(['reviewed_by' => $by->id, 'reviewed_at' => now(), 'review_outcome' => $outcome, 'review_note' => $note])->save();
        Flow::done($s, 'access.break_glass_review');
        $late = $s->review_due_at && $s->reviewed_at->gt($s->review_due_at);
        audit('break_glass.reviewed', "Emergency access by {$s->user?->name} reviewed: {$outcome}" . ($note ? " — {$note}" : ''), $s, [], ['review_outcome' => $outcome], ['late' => $late, 'due' => $s->review_due_at?->toIso8601String()]);
    }

    /**
     * X-05 scheduled: sessions not reviewed by their deadline escalate once — a critical task to every holder of
     * access.review plus a notification; the list shows them as overdue until reviewed.
     */
    public function escalateOverdue(): int
    {
        $n = 0;
        BreakGlassSession::with('user')->whereNull('reviewed_at')->whereNull('review_escalated_at')
            ->whereNotNull('review_due_at')->where('review_due_at', '<', now())->limit(200)->get()
            ->each(function (BreakGlassSession $s) use (&$n) {
                if ($s->isActive()) {
                    $this->end($s, \App\Support\SystemUser::get());
                }
                $s->forceFill(['review_escalated_at' => now()])->save();
                Flow::task(['type' => 'access.break_glass_overdue', 'unique' => true, 'priority' => 'urgent',
                    'title' => "OVERDUE: emergency access by {$s->user?->name} not reviewed",
                    'body' => "Review was due " . $s->review_due_at->timezone((string) (setting('preferences')['timezone'] ?? 'Africa/Nairobi'))->format('d M Y H:i')
                        . ". {$s->actions} action(s) taken. Reason: {$s->reason}",
                    'subject' => $s, 'url' => route('access.break-glass.index'), 'assignee_permission' => 'access.review', 'due_hours' => 4], \App\Support\SystemUser::get());
                audit('break_glass.review_overdue', "Emergency access by {$s->user?->name} not reviewed by its deadline — escalated", $s, [], [], ['due' => $s->review_due_at->toIso8601String()]);
                $n++;
            });

        return $n;
    }
}
