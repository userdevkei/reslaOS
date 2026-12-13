<?php

namespace App\Services\Workflow;

use App\Models\Task;
use App\Models\User;
use App\Services\Access\AccessService;
use App\Services\Numbering\DocumentNumber;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Tasks with SLA due dates and escalation.
 * A task goes to one person (assignee_id) or to a queue: everyone holding assignee_permission (optionally one branch).
 */
class TaskService
{
    public function __construct(private Notifier $notifier, private AccessService $access) {}

    /**
     * @param array{type:string, title:string, body?:?string, subject?:?Model, url?:?string, assignee_id?:?string,
     *              assignee_permission?:?string, branch_id?:?string, priority?:string, due_hours?:?int, due_at?:?\DateTimeInterface,
     *              approval_request_id?:?string, amount?:?float, notify?:bool, email?:bool} $data
     */
    public function open(array $data, ?User $by = null): Task
    {
        $hours = $data['due_hours'] ?? config("workflows.sla_hours.{$data['type']}", config('workflows.sla_hours.default', 24));

        // unique: an open task of this type about this subject already exists → reuse it, notify nobody again.
        if (! empty($data['unique'])) {
            $existing = Task::open()->where('type', $data['type'])
                ->where('subject_type', isset($data['subject']) ? $data['subject']->getMorphClass() : null)
                ->where('subject_id', isset($data['subject']) ? $data['subject']->getKey() : null)
                ->first();
            if ($existing) {
                return $existing;
            }
        }

        $task = Task::create([
            'number'              => DocumentNumber::next('TSK'),
            'type'                => $data['type'],
            'title'               => mb_substr($data['title'], 0, 190),
            'body'                => $data['body'] ?? null,
            'subject_type'        => isset($data['subject']) ? $data['subject']->getMorphClass() : null,
            'subject_id'          => isset($data['subject']) ? $data['subject']->getKey() : null,
            'url'                 => app_path_url($data['url'] ?? null),   // path only: opens on any host
            'assignee_id'         => $data['assignee_id'] ?? null,
            'assignee_permission' => $data['assignee_permission'] ?? null,
            'branch_id'           => $data['branch_id'] ?? null,
            'approval_request_id' => $data['approval_request_id'] ?? null,
            'priority'            => $data['priority'] ?? 'normal',
            'status'              => 'open',
            'due_at'              => isset($data['due_at']) ? $data['due_at'] : ($hours ? now()->addHours((int) $hours) : null),
            'created_by'          => $by?->id ?? auth()->id(),
        ]);

        if ($data['notify'] ?? true) {
            $this->notifier->send(
                $this->recipients($task, $data['amount'] ?? null)->reject(fn ($u) => $u->id === ($by?->id ?? auth()->id())),
                'New task: ' . $task->title, $task->body, $task->url, 'info', $data['email'] ?? true, 'task',
            );
        }

        return $task;
    }

    /** Close every open task about a subject (optionally one type), e.g. when the approval was decided elsewhere. */
    public function closeFor(Model $subject, ?string $type = null, string $status = 'done', ?User $by = null, ?string $note = null): int
    {
        $count = 0;
        Task::open()->where(['subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->getKey()])
            ->when($type, fn ($q) => $q->where('type', $type))
            ->get()
            ->each(function (Task $t) use ($status, $by, $note, &$count) {
                $t->forceFill(['status' => $status, 'completed_by' => $by?->id, 'completed_at' => now(), 'completion_note' => $note])->save();
                $count++;
            });

        return $count;
    }

    public function complete(Task $task, User $by, ?string $note = null): void
    {
        $this->assertOpen($task);
        if ($task->type === 'approval') {
            throw ValidationException::withMessages(['task' => 'Approval tasks close themselves when the item is approved or returned — open it to decide.']);
        }
        $task->forceFill(['status' => 'done', 'completed_by' => $by->id, 'completed_at' => now(), 'completion_note' => $note])->save();
    }

    /** Take a queue task: it becomes yours and leaves the others' lists. */
    public function claim(Task $task, User $by): void
    {
        $this->assertOpen($task);
        $task->forceFill(['assignee_id' => $by->id, 'status' => 'in_progress'])->save();
    }

    public function reassign(Task $task, User $to, User $by): void
    {
        $this->assertOpen($task);
        $task->forceFill(['assignee_id' => $to->id])->save();
        $this->notifier->send($to, 'Task assigned to you: ' . $task->title, "Assigned by {$by->name}.", $task->url, 'info', true, 'task');
    }

    public function cancel(Task $task, User $by, string $note): void
    {
        $this->assertOpen($task);
        $task->forceFill(['status' => 'cancelled', 'completed_by' => $by->id, 'completed_at' => now(), 'completion_note' => $note])->save();
    }

    /**
     * Scheduled: mark SLA breaches and escalate. Each further SLA period past due raises the level (max configured),
     * notifying the assignee/queue and the holders of the escalation permission; the top level also notifies super admins.
     */
    public function escalate(): int
    {
        $max   = (int) config('workflows.escalation.max_level', 3);
        $every = max(1, (int) config('workflows.escalation.repeat_hours', 24));
        $count = 0;

        Task::open()->whereNotNull('due_at')->where('due_at', '<', now())->where('escalation_level', '<', $max)
            ->where(fn ($q) => $q->whereNull('last_escalated_at')->orWhere('last_escalated_at', '<', now()->subHours($every)))
            ->orderBy('due_at')->limit(200)->get()
            ->each(function (Task $task) use ($max, &$count) {
                DB::transaction(function () use ($task, $max) {
                    $level = $task->escalation_level + 1;
                    $task->forceFill(['breached_at' => $task->breached_at ?? now(), 'escalation_level' => $level, 'last_escalated_at' => now(),
                                      'priority' => $level >= 2 ? 'urgent' : 'high'])->save();

                    $who = $this->recipients($task);
                    $who = $who->merge($this->access->usersWithPermission(config('workflows.escalation.permission', 'tasks.escalations')));
                    if ($level >= $max) {
                        $who = $who->merge(User::where('is_platform_admin', true)->where('is_active', true)->get());
                    }
                    $late = $task->due_at->diffForHumans(now(), \Carbon\CarbonInterface::DIFF_ABSOLUTE);
                    $this->notifier->send($who, "Overdue (level {$level}): {$task->title}", "{$task->number} was due " . $task->due_at->format('d M Y H:i') . " ({$late} ago).",
                        $task->url ?? route('tasks.index'), 'danger', true, 'escalation');

                    audit('updated', "Task {$task->number} escalated to level {$level}", $task, [], [], ['escalation_level' => $level]);
                });
                $count++;
            });

        return $count;
    }

    /** People a task concerns: its assignee, or everyone in its permission queue. */
    public function recipients(Task $task, ?float $amount = null): \Illuminate\Support\Collection
    {
        if ($task->assignee_id) {
            return User::whereKey($task->assignee_id)->get();
        }

        $users = $task->assignee_permission ? $this->access->usersWithPermission($task->assignee_permission, $amount) : collect();

        // Branch queue: only people who work that branch (or every branch). Nobody qualifies → the whole queue, so it is never lost.
        if ($task->branch_id && $users->isNotEmpty()) {
            $inBranch = \Illuminate\Support\Facades\DB::table('user_branches')->where('branch_id', $task->branch_id)->whereIn('user_id', $users->pluck('id'))->pluck('user_id')->flip();
            $scoped = $users->filter(fn ($u) => isset($inBranch[$u->id]) || $u->is_platform_admin || $u->can('data.all_branches'));
            $users = $scoped->isNotEmpty() ? $scoped->values() : $users;
        }

        return $users;
    }

    private function assertOpen(Task $task): void
    {
        if (! in_array($task->status, ['open', 'in_progress'], true)) {
            throw ValidationException::withMessages(['task' => "{$task->number} is already " . strtolower(Task::STATUSES[$task->status][0]) . '.']);
        }
    }
}
