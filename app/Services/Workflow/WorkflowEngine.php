<?php

namespace App\Services\Workflow;

use App\Models\ApprovalRequest;
use App\Models\User;
use App\Models\WorkflowHistory;
use App\Models\WorkflowInstance;
use App\Services\Access\AccessService;
use App\Services\Numbering\DocumentNumber;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * FND-03 configurable state machines (config/workflows.php → definitions).
 *
 * A definition has states (label, tone, optional task) and transitions:
 *   from[], to, permission, label, requires_note, maker_checker (actor ≠ whoever moved it into the current state),
 *   guard [Class, method] (returns an error message or null), approval [levels by amount] on the transition that
 *   STARTS an approval, approves/rejects on the transitions that DECIDE it; after [Class, method] runs in the same
 *   transaction once the state has changed; hidden transitions are run by module screens, not the generic panel.
 * Multi-level approvals: each level has its own permission (and the approver's value ceiling must cover the amount);
 * the state changes only when the last level approves. A super admin is exempt from maker-checker, and their own
 * submissions are approved in the same step (admin_auto_approve).
 *
 * Every change: workflow_history (append-only) + subject state column + audit + outbox event + tasks/notifications.
 */
class WorkflowEngine
{
    public function __construct(
        private TaskService $tasks,
        private EventBus $events,
        private AccessService $access,
        private Notifier $notifier,
    ) {}

    public function definition(string $workflow): array
    {
        return config("workflows.definitions.{$workflow}") ?? throw new \InvalidArgumentException("Unknown workflow {$workflow}.");
    }

    public function instance(Model $subject, string $workflow): WorkflowInstance
    {
        $def = $this->definition($workflow);

        return WorkflowInstance::firstOrCreate(
            ['workflow' => $workflow, 'subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->getKey()],
            ['state' => $subject->getAttribute($def['state_column'] ?? 'status') ?: $def['initial'], 'entered_at' => now(),
             'entered_by' => $subject->getAttribute('created_by')],
        );
    }

    public function state(Model $subject, string $workflow): string
    {
        return $this->instance($subject, $workflow)->state;
    }

    public function stateLabel(string $workflow, string $state): array
    {
        $s = $this->definition($workflow)['states'][$state] ?? [];

        return [$s['label'] ?? ucfirst(str_replace('_', ' ', $state)), $s['tone'] ?? ''];
    }

    public function pendingApproval(Model $subject, string $workflow): ?ApprovalRequest
    {
        return ApprovalRequest::where(['workflow' => $workflow, 'subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->getKey(), 'status' => 'pending'])->latest()->first();
    }

    /** Transitions this user may run now: [key => definition]. */
    public function available(Model $subject, string $workflow, User $user): array
    {
        $out = [];
        foreach ($this->definition($workflow)['transitions'] as $key => $t) {
            // hidden: run from a module screen (needs its own form), not from the generic panel.
            if (empty($t['hidden']) && $this->blocker($subject, $workflow, $key, $user) === null) {
                $out[$key] = $t;
            }
        }

        return $out;
    }

    /** Why this user cannot run the transition now (null = allowed). */
    public function blocker(Model $subject, string $workflow, string $transition, User $user, ?string $note = null, bool $checkNote = false): ?string
    {
        $def = $this->definition($workflow);
        $t   = $def['transitions'][$transition] ?? null;
        if (! $t) {
            return 'Unknown action.';
        }
        $instance = $this->instance($subject, $workflow);

        if (! in_array($instance->state, (array) $t['from'], true)) {
            return 'Not possible while ' . strtolower($this->stateLabel($workflow, $instance->state)[0]) . '.';
        }
        if (! empty($t['approves']) || ! empty($t['rejects'])) {
            $request = $this->pendingApproval($subject, $workflow);
            $step    = $request?->currentStep();
            $perm    = $step['permission'] ?? $t['permission'] ?? null;
            if ($perm && ! Gate::forUser($user)->allows($perm)) {
                return 'You do not have the approval permission for this level.';
            }
            if (! empty($t['approves']) && $request?->amount !== null && $perm && ! $this->access->allows($user, $perm, (float) $request->amount)) {
                return 'The amount is above your approval limit.';
            }
            if (! $user->is_platform_admin && $request) {
                $deciders = collect($request->steps)->pluck('decided_by')->filter()->all();
                if ($request->requested_by === $user->id || in_array($user->id, $deciders, true)) {
                    return 'Maker-checker: a different person must decide this level.';
                }
            }
        } elseif (! empty($t['permission']) && ! Gate::forUser($user)->allows($t['permission'])) {
            return 'You do not have permission.';
        }
        if (! empty($t['maker_checker']) && ! $user->is_platform_admin && $instance->entered_by === $user->id) {
            return 'Maker-checker: someone other than the person who moved it here must do this.';
        }
        if (! empty($t['guard'])) {
            [$class, $method] = $t['guard'];
            if ($message = app($class)->{$method}($subject, $user)) {
                return $message;
            }
        }
        if ($checkNote && ! empty($t['requires_note']) && blank($note)) {
            return 'Add a note explaining why.';
        }

        return null;
    }

    /** Run a transition. Returns the new state. */
    public function apply(Model $subject, string $workflow, string $transition, User $user, ?string $note = null, array $context = []): string
    {
        if ($message = $this->blocker($subject, $workflow, $transition, $user, $note, true)) {
            throw ValidationException::withMessages(['workflow' => $message]);
        }

        $state = DB::transaction(function () use ($subject, $workflow, $transition, $user, $note, $context) {
            $def      = $this->definition($workflow);
            $t        = $def['transitions'][$transition];
            $instance = WorkflowInstance::lockForUpdate()->findOrFail($this->instance($subject, $workflow)->id);

            // Multi-level approval: approve the current level; move state only after the last level.
            if (! empty($t['approves']) && $request = $this->pendingApproval($subject, $workflow)) {
                if ($this->decideLevel($request, $user, true, $note, $subject, $workflow)) {
                    $this->history($instance, $transition . ':level', $instance->state, $instance->state, $user, $note);
                    $this->events->record("workflow.{$workflow}.level_approved", $subject, ['level' => $request->current_level - 1]);

                    return $instance->state;
                }
            }
            if (! empty($t['rejects']) && $request = $this->pendingApproval($subject, $workflow)) {
                $this->decideLevel($request, $user, false, $note, $subject, $workflow);
            }

            $from = $instance->state;
            $to   = $t['to'];
            $instance->forceFill(['previous_state' => $from, 'state' => $to, 'entered_by' => $user->id, 'entered_at' => now(),
                                  'context' => array_merge($instance->context ?? [], $context)])->save();
            $this->history($instance, $transition, $from, $to, $user, $note);

            if ($column = $def['state_column'] ?? 'status') {
                $subject->forceFill([$column => $to])->save();
            }

            // Module hook, same transaction: after => [Class, method](subject, user, note, from, to, context).
            if ($hook = $t['after'] ?? null) {
                app($hook[0])->{$hook[1]}($subject, $user, $note, $from, $to, $context);
            }

            // Leaving a state with an approval still open (cancel, expire, revise…): that approval is void.
            if (empty($t['approves']) && empty($t['rejects']) && empty($t['approval']) && ($open = $this->pendingApproval($subject, $workflow))) {
                $open->forceFill(['status' => 'cancelled'])->save();
            }

            // Tasks of the old state are finished; the new state may open its own.
            $this->tasks->closeFor($subject, null, 'done', $user, ($t['label'] ?? ucfirst($transition)) . ($note ? ': ' . $note : ''));
            if (! empty($t['approval'])) {
                $this->openApproval($subject, $workflow, $t['approval'], $user, $note);
            } elseif ($task = $def['states'][$to]['task'] ?? null) {
                $this->tasks->open($this->taskData($task, $subject, $workflow), $user);
            }

            $prefix = $def['event'] ?? "workflow.{$workflow}";
            $this->events->record("{$prefix}.{$transition}", $subject, ['from' => $from, 'to' => $to, 'note' => $note]);

            // Tell the person who started it when someone else decides.
            if ((! empty($t['approves']) || ! empty($t['rejects'])) && ($maker = $subject->getAttribute('created_by')) && $maker !== $user->id) {
                $this->notifier->send(User::whereKey($maker)->get(), ($def['label'] ?? 'Request') . ': ' . $this->label($subject) . ' ' . ($t['past'] ?? $to),
                    $note, $this->url($subject, $workflow), ! empty($t['rejects']) ? 'warning' : 'success', true, 'workflow');
            }

            return $to;
        });

        // Super admin: no second approval needed for what they submit.
        $t = $this->definition($workflow)['transitions'][$transition];
        if (! empty($t['approval']) && $user->is_platform_admin && config('workflows.admin_auto_approve', true)) {
            $approve = collect($this->definition($workflow)['transitions'])->filter(fn ($x) => ! empty($x['approves']))->keys()->first();
            while ($approve && $this->pendingApproval($subject, $workflow)) {
                $state = $this->apply($subject->refresh(), $workflow, $approve, $user, 'Approved by super admin.');
            }
        }

        return $state;
    }

    /* ------------------------------------------------------------------ */

    private function openApproval(Model $subject, string $workflow, array $cfg, User $user, ?string $note): ApprovalRequest
    {
        $amount = null;
        if (! empty($cfg['amount'])) {
            $amount = is_array($cfg['amount']) ? app($cfg['amount'][0])->{$cfg['amount'][1]}($subject) : (float) $subject->getAttribute($cfg['amount']);
        }
        $all    = is_string($cfg['levels'] ?? null) ? (array) config($cfg['levels'], []) : ($cfg['levels'] ?? []);   // levels may name a config key
        $levels = array_values(array_filter($all, fn ($l) => $amount === null || $amount >= (float) ($l['min_amount'] ?? 0)));
        if (! $levels) {
            $levels = [$all[0] ?? ['label' => 'Approval', 'permission' => $cfg['permission'] ?? null]];
        }
        $steps = [];
        foreach ($levels as $i => $l) {
            $steps[] = ['level' => $i + 1, 'label' => $l['label'] ?? 'Approval', 'permission' => $l['permission'], 'status' => 'pending',
                        'decided_by' => null, 'decided_at' => null, 'note' => null];
        }

        $request = ApprovalRequest::create([
            'number'        => DocumentNumber::next('APR'),
            'workflow'      => $workflow,
            'subject_type'  => $subject->getMorphClass(),
            'subject_id'    => $subject->getKey(),
            'subject_label' => mb_substr($this->label($subject), 0, 190),
            'url'           => $this->url($subject, $workflow),
            'amount'        => $amount,
            'status'        => 'pending',
            'steps'         => $steps,
            'current_level' => 1,
            'requested_by'  => $user->id,
            'branch_id'     => $subject->getAttribute('branch_id'),
            'reason'        => $note,
        ]);
        $this->openLevelTask($request, $subject, $workflow, $user);

        return $request;
    }

    /** Record a decision on the current level. Returns true when more levels remain (approved, not finished). */
    private function decideLevel(ApprovalRequest $request, User $user, bool $approve, ?string $note, Model $subject, string $workflow): bool
    {
        $steps = $request->steps;
        foreach ($steps as &$step) {
            if ($step['level'] === $request->current_level) {
                $step = array_merge($step, ['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $user->id, 'decided_at' => now()->toIso8601String(), 'note' => $note]);
            }
        }
        unset($step);

        $this->tasks->closeFor($request, 'approval', 'done', $user, ($approve ? 'Approved' : 'Returned') . ($note ? ': ' . $note : ''));

        $more = $approve && $request->current_level < count($steps);
        $request->forceFill([
            'steps'         => $steps,
            'current_level' => $more ? $request->current_level + 1 : $request->current_level,
            'status'        => $more ? 'pending' : ($approve ? 'approved' : 'rejected'),
            'decided_by'    => $more ? null : $user->id,
            'decided_at'    => $more ? null : now(),
            'decision_note' => $more ? null : $note,
        ])->save();

        if ($more) {
            $this->openLevelTask($request, $subject, $workflow, $user);
        }

        return $more;
    }

    private function openLevelTask(ApprovalRequest $request, Model $subject, string $workflow, User $by): void
    {
        $step = $request->currentStep();
        $def  = $this->definition($workflow);
        $this->tasks->open([
            'type'                => 'approval',
            'title'               => ($step['label'] ?? 'Approve') . ': ' . $this->label($subject),
            'body'                => ($def['label'] ?? 'Approval') . ($request->amount !== null ? ' · KES ' . number_format((float) $request->amount, 2) : '')
                                     . (count($request->steps) > 1 ? " · level {$request->current_level} of " . count($request->steps) : '') . ($request->reason ? "\n" . $request->reason : ''),
            'subject'             => $request,
            'url'                 => $request->url,
            'assignee_permission' => $step['permission'] ?? null,
            'branch_id'           => $request->branch_id,
            'approval_request_id' => $request->id,
            'amount'              => $request->amount !== null ? (float) $request->amount : null,
            'due_hours'           => $def['approval_sla_hours'] ?? null,
        ], $by);
    }

    private function taskData(array $task, Model $subject, string $workflow): array
    {
        return [
            'type'                => $task['type'] ?? 'follow_up',
            'title'               => str_replace(':label', $this->label($subject), $task['title'] ?? 'Follow up :label'),
            'subject'             => $subject,
            'url'                 => $this->url($subject, $workflow),
            'assignee_permission' => $task['permission'] ?? null,
            'branch_id'           => $subject->getAttribute('branch_id'),
            'due_hours'           => $task['sla_hours'] ?? null,
        ];
    }

    private function history(WorkflowInstance $instance, string $transition, ?string $from, string $to, User $user, ?string $note): void
    {
        WorkflowHistory::create([
            'instance_id' => $instance->id, 'transition' => $transition, 'from_state' => $from, 'to_state' => $to,
            'actor_id' => $user->id, 'note' => $note ? mb_substr($note, 0, 500) : null, 'created_at' => now()->format('Y-m-d H:i:s.u'),
        ]);
    }

    private function label(Model $subject): string
    {
        return method_exists($subject, 'getAuditLabel') ? $subject->getAuditLabel() : class_basename($subject) . ' ' . $subject->getKey();
    }

    private function url(Model $subject, string $workflow): ?string
    {
        $route = $this->definition($workflow)['route'] ?? null;

        return $route ? route($route, $subject) : null;
    }
}
