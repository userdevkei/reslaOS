<?php

namespace App\Services\Hr;

use App\Models\Employee;
use App\Models\EmployeeChangeRequest;
use App\Models\EmployeeEvent;
use App\Models\User;
use App\Services\Files\EvidenceService;
use App\Services\Numbering\DocumentNumber;
use App\Services\Workflow\Flow;
use App\Services\Workflow\WorkflowEngine;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * M019 employee master and lifecycle.
 *
 *  - Salary, job, branch, supervisor and status change only through an approved lifecycle event (employee_events),
 *    so every change to pay or position has a requester, an approver, a date and a reason.
 *  - Bank / M-Pesa details change only through a change request decided by a second person (payment-diversion fraud).
 *  - Exit deactivates the linked login and ends its sessions on the exit date.
 */
class EmployeeService
{
    /** Editable directly (non-sensitive). */
    public const BASIC = ['first_name', 'middle_name', 'last_name', 'sex', 'phone', 'personal_email', 'work_email', 'address',
                          'employment_type', 'probation_end', 'contract_end', 'notes'];
    /** Editable directly by hr.sensitive (identity and statutory numbers, tax flags). */
    public const STATUTORY = ['national_id', 'kra_pin', 'nssf_no', 'shif_no', 'date_of_birth', 'is_resident', 'disability_exempt', 'disability_cert_expiry',
                              'nssf_exempt', 'nssf_tier2_contracted_out', 'on_payroll'];
    public const BANK = ['payment_method', 'bank_name', 'bank_branch', 'bank_code', 'account_no', 'account_name', 'mpesa_phone'];

    public function __construct(private WorkflowEngine $workflow, private EvidenceService $evidence) {}

    public function create(array $data, User $by): Employee
    {
        return DB::transaction(function () use ($data, $by) {
            $sensitive = Gate::forUser($by)->allows('hr.sensitive');
            $allowed   = array_merge(self::BASIC, ['job_title', 'grade', 'branch_id', 'department_id', 'supervisor_id', 'hire_date'], $sensitive ? array_merge(self::STATUTORY, self::BANK, ['basic_salary']) : []);
            $emp = new Employee(array_intersect_key($data, array_flip($allowed)));
            $emp->number = filled($data['number'] ?? null) ? strtoupper(trim($data['number'])) : DocumentNumber::code('EMP', 4);
            $emp->kra_pin = $emp->kra_pin ? strtoupper($emp->kra_pin) : null;
            if (! $emp->probation_end && in_array($emp->employment_type, ['permanent', 'contract'], true) && empty($data['skip_probation'])) {
                $emp->probation_end = $emp->hire_date->copy()->addMonthsNoOverflow((int) config('hr.probation_months', 6))->subDay();
            }
            $emp->status     = $emp->probation_end && $emp->probation_end->isFuture() ? 'probation' : 'active';
            $emp->created_by = $by->id;
            $emp->save();

            $mode = $data['login_mode'] ?? (filled($data['user_id'] ?? null) ? 'link' : 'none');
            if ($mode === 'link' && filled($data['user_id'] ?? null) && Gate::forUser($by)->allows('hr.link_users')) {
                $this->linkUser($emp, User::findOrFail($data['user_id']), $by);
            } elseif ($mode === 'create' && Gate::forUser($by)->allows('hr.link_users') && Gate::forUser($by)->allows('users.create')) {
                $this->createLogin($emp, $data, $by);
            }
            // Hire is recorded as an approved event so the history starts at the beginning.
            EmployeeEvent::create(['number' => DocumentNumber::next('HRE'), 'employee_id' => $emp->id, 'type' => 'hire', 'effective_date' => $emp->hire_date,
                'changes' => ['job_title' => [null, $emp->job_title], 'branch_id' => [null, $emp->branch_id]], 'status' => 'approved', 'applied_at' => now(),
                'reason' => 'Employee record created', 'created_by' => $by->id]);
            Flow::event('employee.hired', $emp, ['number' => $emp->number]);

            return $emp;
        });
    }

    /** Direct edits. Salary, position and bank fields are refused here — they have their own controlled paths. */
    public function update(Employee $emp, array $data, User $by): Employee
    {
        $allowed = Gate::forUser($by)->allows('hr.sensitive') ? array_merge(self::BASIC, self::STATUTORY) : self::BASIC;
        $values  = array_intersect_key($data, array_flip($allowed));
        if (isset($values['kra_pin'])) {
            $values['kra_pin'] = strtoupper($values['kra_pin']);
        }
        $emp->fill($values)->save();

        return $emp;
    }

    /**
     * New login for the employee: name/phone from the employee record, chosen email and roles (only roles the actor may assign),
     * then linked. With no password given, the caller emails a set-password link after commit (see EmployeeController).
     */
    /**
     * Employees from existing logins: one employee per user, linked to it. Name, phone and work email come from the user;
     * branch is the user's only branch, else the default given. Pay is not known yet, so they start off payroll with no
     * salary — HR completes statutory and pay details on each record and puts them on payroll.
     *
     * @return array{created: Employee[], skipped: string[]}
     */
    public function createFromUsers(array $userIds, array $defaults, User $by): array
    {
        $users = User::whereIn('id', $userIds)->where('is_active', true)->with('roles:id,name')->get();
        $linked = Employee::withoutGlobalScope(\App\Support\Scope\BranchScope::class)->whereIn('user_id', $users->pluck('id'))->pluck('user_id')->all();
        $userBranches = \Illuminate\Support\Facades\DB::table('user_branches')->whereIn('user_id', $users->pluck('id'))->get()->groupBy('user_id');
        $out = ['created' => [], 'skipped' => []];
        foreach ($users as $u) {
            if (in_array($u->id, $linked, true)) {
                $out['skipped'][] = "{$u->name} (already an employee)";
                continue;
            }
            $ub = $userBranches[$u->id] ?? collect();
            $emp = $this->create([
                'first_name' => $u->first_name, 'middle_name' => $u->middle_name, 'last_name' => $u->last_name, 'phone' => $u->phone, 'work_email' => $u->email,
                'job_title' => ($defaults['job_title_from_role'] ?? false) ? $u->roles->pluck('name')->first() : ($defaults['job_title'] ?? null),
                'employment_type' => $defaults['employment_type'], 'hire_date' => $defaults['hire_date'],
                'branch_id' => $ub->count() === 1 ? $ub->first()->branch_id : ($defaults['branch_id'] ?? null),
                'department_id' => $defaults['department_id'] ?? null, 'skip_probation' => $defaults['skip_probation'] ?? false,
                'login_mode' => 'link', 'user_id' => $u->id,
            ], $by);
            $emp->forceFill(['on_payroll' => false])->save();   // no salary yet: HR completes pay details first
            $out['created'][] = $emp;
        }
        if ($out['created']) {
            audit('hr.employees_from_users', count($out['created']) . ' employee record(s) created from user accounts', null);
        }

        return $out;
    }

    public function createLogin(Employee $emp, array $data, User $by): User
    {
        if ($emp->user_id) {
            throw ValidationException::withMessages(['login_email' => "{$emp->name} already has a login."]);
        }
        $allowedRoles = app(\App\Services\Access\AccessService::class)->assignableRoleIds($by);
        $roles = array_values(array_intersect($data['login_roles'] ?? [], $allowedRoles));
        $user = new User();
        $user->fill(['first_name' => $emp->first_name, 'middle_name' => $emp->middle_name, 'last_name' => $emp->last_name,
            'email' => \Illuminate\Support\Str::lower(trim($data['login_email'])), 'phone' => $emp->phone]);
        $user->password = filled($data['login_password'] ?? null) ? $data['login_password'] : \Illuminate\Support\Str::random(40);
        $user->is_active = true;
        $user->save();
        app(\App\Services\Access\AccessService::class)->syncUserRoles($user, $roles, $by);
        if ($emp->branch_id) {   // BR22: works in the employee's branch until an administrator widens it
            \App\Models\UserBranch::create(['user_id' => $user->id, 'branch_id' => $emp->branch_id, 'granted_by' => $by->id]);
        }
        audit('user.created', "Login {$user->email} created for employee {$emp->number} {$emp->name}", $user);
        $this->linkUser($emp, $user, $by);

        return $user;
    }

    public function linkUser(Employee $emp, ?User $user, User $by): void
    {
        if ($user && ($other = Employee::where('user_id', $user->id)->whereKeyNot($emp->id)->first())) {
            throw ValidationException::withMessages(['user_id' => "That login already belongs to {$other->name} ({$other->number})."]);
        }
        $old = $emp->user_id;
        $emp->forceFill(['user_id' => $user?->id])->save();
        audit($user ? 'employee.user_linked' : 'employee.user_unlinked', ($user ? "Linked {$emp->name} to login {$user->email}" : "Unlinked login from {$emp->name}"),
            $emp, ['user_id' => $old], ['user_id' => $user?->id]);
    }

    /* ---------------- bank details: second-person approval ---------------- */

    public function requestBankChange(Employee $emp, array $data, User $by): EmployeeChangeRequest
    {
        if ($emp->changeRequests()->where('status', 'pending')->exists()) {
            throw ValidationException::withMessages(['bank' => 'A bank-detail change is already awaiting approval.']);
        }
        $req = $emp->changeRequests()->create(['kind' => 'bank_details', 'payload' => array_intersect_key($data, array_flip(self::BANK)), 'requested_by' => $by->id]);
        if ($by->is_platform_admin) {
            $this->decideBankChange($req, true, $by, 'Recorded by super admin.');
        } else {
            Flow::task(['type' => 'hr_bank_change', 'title' => "Approve bank-detail change for {$emp->name} ({$emp->number})", 'subject' => $emp,
                'url' => route('hr.employees.show', [$emp, 'tab' => 'pay']), 'assignee_permission' => 'hr.approve', 'priority' => 'high'], $by);
        }

        return $req;
    }

    public function decideBankChange(EmployeeChangeRequest $req, bool $approve, User $by, ?string $note = null): void
    {
        if ($req->status !== 'pending') {
            throw ValidationException::withMessages(['bank' => 'This change was already decided.']);
        }
        if ($req->requested_by === $by->id && ! $by->is_platform_admin) {
            throw ValidationException::withMessages(['bank' => 'Maker-checker: someone other than the requester must decide this.']);
        }
        DB::transaction(function () use ($req, $approve, $by, $note) {
            $req->forceFill(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $by->id, 'decided_at' => now(), 'note' => $note])->save();
            if ($approve) {
                $req->employee->forceFill($req->payload)->save();
            }
            Flow::done($req->employee, 'hr_bank_change', 'done', $by, $approve ? 'Approved' : 'Rejected');
            audit('employee.bank_change_' . ($approve ? 'approved' : 'rejected'), ($approve ? 'Approved' : 'Rejected') . " bank-detail change for {$req->employee->name}", $req->employee);
            Flow::notify($req->requested_by, 'Bank-detail change ' . ($approve ? 'approved' : 'rejected') . ": {$req->employee->name}", $note,
                route('hr.employees.show', [$req->employee, 'tab' => 'pay']), $approve ? 'success' : 'warning');
        });
    }

    /* ---------------- lifecycle events ---------------- */

    /** @param array $to  new values for the fields the event type changes */
    public function raiseEvent(Employee $emp, string $type, string $effective, array $to, ?string $reason, ?UploadedFile $file, User $by): EmployeeEvent
    {
        $def = config("hr.events.{$type}") ?? throw ValidationException::withMessages(['type' => 'Unknown event type.']);
        if ($emp->status === 'exited' && $type !== 'exit') {
            throw ValidationException::withMessages(['type' => 'This employee has exited.']);
        }
        if ($emp->events()->whereIn('status', ['draft', 'pending'])->where('type', $type)->exists()) {
            throw ValidationException::withMessages(['type' => 'An event of this type is already open for this employee.']);
        }
        if (in_array('basic_salary', $def['fields'], true) && ! Gate::forUser($by)->allows('hr.sensitive')) {
            unset($to['basic_salary']);
        }
        $changes = [];
        foreach ($def['fields'] as $f) {
            if (array_key_exists($f, $to) && $to[$f] !== null && $to[$f] !== '' && (string) $this->raw($emp, $f) !== (string) $to[$f]) {
                $changes[$f] = [$this->raw($emp, $f), $to[$f]];
            }
        }
        if ($def['fields'] && ! $changes) {
            throw ValidationException::withMessages(['type' => 'Nothing would change. Enter the new values.']);
        }

        return DB::transaction(function () use ($emp, $type, $effective, $changes, $reason, $file, $by) {
            $event = EmployeeEvent::create(['number' => DocumentNumber::next('HRE'), 'employee_id' => $emp->id, 'type' => $type, 'effective_date' => $effective,
                'changes' => $changes ?: null, 'amount' => isset($changes['basic_salary']) ? (float) $changes['basic_salary'][1] : null,
                'reason' => $reason, 'status' => 'draft', 'created_by' => $by->id]);
            if ($file) {
                $event->forceFill(['evidence_file_id' => $this->evidence->store($file, 'hr_event', $event, $by)->id])->save();
            }
            $this->workflow->apply($event, 'employee_event', 'submit', $by, $reason);

            return $event->refresh();
        });
    }

    /** Workflow hook (approve, final level). Applies at once when the date has come; otherwise housekeeping applies it on the day. */
    public function onEventApproved(EmployeeEvent $event, User $by): void
    {
        if ($event->effective_date->lte(today())) {
            $this->applyEvent($event, $by);
        }
        Flow::notify($event->created_by, "{$event->typeLabel()} approved: {$event->employee->name}",
            $event->applied_at ? 'Applied to the employee record.' : 'Takes effect on ' . $event->effective_date->format('d M Y') . '.', route('hr.events.show', $event), 'success');
    }

    public function submitBlocker(EmployeeEvent $event, User $user): ?string
    {
        if ($event->type === 'hire') {
            return 'The hire record is part of the employee file, not an approval.';
        }

        return $event->employee->status === 'exited' && $event->type !== 'exit' ? 'This employee has exited.' : null;
    }

    public function cancelBlocker(EmployeeEvent $event, User $user): ?string
    {
        if ($event->type === 'hire') {
            return 'The hire record cannot be cancelled.';
        }

        return $event->applied_at ? 'Already applied to the record. Raise a new event to reverse it.' : null;
    }

    public function applyEvent(EmployeeEvent $event, ?User $by = null): void
    {
        if ($event->applied_at || $event->status !== 'approved') {
            return;
        }
        DB::transaction(function () use ($event, $by) {
            $emp = Employee::lockForUpdate()->findOrFail($event->employee_id);
            $values = collect($event->changes ?? [])->map(fn ($pair) => $pair[1])->all();

            switch ($event->type) {
                case 'confirmation':
                    $values += ['confirmed_on' => $event->effective_date->toDateString()];
                    $values['status'] = 'active';
                    break;
                case 'probation_extend':
                    $values['status'] = 'probation';
                    break;
                case 'suspension':
                    $values['status'] = 'suspended';
                    break;
                case 'reinstatement':
                    $values['status'] = 'active';
                    break;
                case 'notice':
                    $values['status'] = 'on_notice';
                    break;
                case 'exit':
                    $values += ['exit_date' => $event->effective_date->toDateString()];
                    $values['status'] = 'exited';
                    break;
            }
            $emp->forceFill($values)->save();
            $event->forceFill(['applied_at' => now()])->save();

            if ($event->type === 'exit') {
                $this->offboard($emp, $event, $by);
            }
            Flow::event('employee.' . $event->type, $emp, ['event' => $event->number, 'effective' => $event->effective_date->toDateString()]);
        });
    }

    /** Exit: login off, sessions ended, recurring pay items ended, HR checklist task opened. */
    private function offboard(Employee $emp, EmployeeEvent $event, ?User $by): void
    {
        if ($emp->user && $emp->user->is_active) {
            $emp->user->forceFill(['is_active' => false])->save();
            DB::table('sessions')->where('user_id', $emp->user_id)->delete();
            audit('employee.login_disabled', "Login {$emp->user->email} disabled on exit of {$emp->name}", $emp->user);
        }
        $emp->payItems()->where('is_active', true)->whereNull('end_period')->update(['end_period' => $event->effective_date->format('Y-m')]);
        $emp->leaveRequests()->whereIn('status', ['draft', 'pending'])->where('start_date', '>', $event->effective_date)->update(['status' => 'cancelled']);
        Flow::task(['type' => 'hr_offboarding', 'title' => "Offboarding: {$emp->name} ({$emp->number}) — exit " . $event->effective_date->format('d M Y'),
            'body' => implode("\n", array_map(fn ($l) => '• ' . $l, config('hr.offboarding_checklist', []))), 'subject' => $emp,
            'url' => route('hr.employees.show', $emp), 'assignee_permission' => 'hr.manage', 'due_hours' => 72], $by);
    }

    /** Housekeeping: approved events whose date has arrived. */
    public function applyDue(): int
    {
        $n = 0;
        EmployeeEvent::where('status', 'approved')->whereNull('applied_at')->whereDate('effective_date', '<=', today())->orderBy('effective_date')
            ->each(function (EmployeeEvent $e) use (&$n) { $this->applyEvent($e, \App\Support\SystemUser::get()); $n++; });

        return $n;
    }

    /** Housekeeping: probation ends, contract ends, expiring documents and certificates → HR tasks (once each). */
    public function reminders(): int
    {
        $n = 0;
        $soon = today()->addDays((int) config('hr.document_reminder_days', 30));
        $task = function (string $type, string $title, $subject, string $url) use (&$n) {
            if (! \App\Models\Task::query()->open()->where('type', $type)->where('subject_id', $subject->getKey())->exists()) {
                Flow::task(['type' => $type, 'title' => $title, 'subject' => $subject, 'url' => $url, 'assignee_permission' => 'hr.manage', 'due_hours' => 120], \App\Support\SystemUser::get());
                $n++;
            }
        };
        Employee::where('status', 'probation')->whereDate('probation_end', '<=', today()->addDays(14))->each(fn ($e) =>
            $task('hr_probation', "Probation ends {$e->probation_end->format('d M Y')}: confirm or extend {$e->name}", $e, route('hr.employees.show', $e)));
        Employee::current()->whereNotNull('contract_end')->whereDate('contract_end', '<=', $soon)->each(fn ($e) =>
            $task('hr_contract', "Contract ends {$e->contract_end->format('d M Y')}: renew or exit {$e->name}", $e, route('hr.employees.show', $e)));
        \App\Models\EmployeeDocument::whereNotNull('expires_on')->whereDate('expires_on', '<=', $soon)->whereNull('reminded_at')
            ->whereHas('employee', fn ($q) => $q->current())->with('employee')->each(function ($d) use ($task) {
                $task('hr_document', "{$d->title} for {$d->employee->name} expires {$d->expires_on->format('d M Y')}", $d, route('hr.employees.show', [$d->employee, 'tab' => 'documents']));
                $d->forceFill(['reminded_at' => now()])->save();
            });

        return $n;
    }

    private function raw(Employee $emp, string $field): mixed
    {
        $v = $emp->getAttribute($field);

        return $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : ($field === 'basic_salary' ? (string) (float) $v : $v);
    }
}
