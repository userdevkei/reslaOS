<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeChangeRequest;
use App\Models\EmployeeContact;
use App\Models\EmployeeDocument;
use App\Models\EmployeeEvent;
use App\Models\EmployeeSkill;
use App\Models\PayItem;
use App\Models\Skill;
use App\Models\User;
use App\Services\Files\EvidenceService;
use App\Services\Hr\EmployeeService;
use App\Services\Hr\LeaveService;
use App\Support\SimpleSheet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** M019 employee directory, records, lifecycle events, contacts, documents, skills. */
class EmployeeController extends Controller
{
    private const TABS = ['overview' => ['Overview', 'users'], 'history' => ['Lifecycle', 'clock'], 'pay' => ['Pay & statutory', 'credit-card'], 'leave' => ['Leave', 'calendar'],
                          'attendance' => ['Attendance', 'check'], 'documents' => ['Documents', 'file-text'], 'skills' => ['Skills', 'star'], 'payslips' => ['Payslips', 'file-text'],
                          'channels' => ['Company channels', 'message']];

    public function __construct(private EmployeeService $employees, private LeaveService $leave) {}

    public function index(Request $request): View
    {
        $status = $request->query('status', 'current');
        $list = Employee::with(['branch:id,name', 'department:id,name', 'supervisor:id,first_name,last_name', 'user:id,email,is_active'])
            ->when($status === 'current', fn ($q) => $q->current())->when(! in_array($status, ['current', 'all'], true), fn ($q) => $q->where('status', $status))
            ->when($request->query('branch'), fn ($q, $b) => $q->where('branch_id', $b))->when($request->query('department'), fn ($q, $d) => $q->where('department_id', $d))
            ->orderBy('number')->get();

        return view('hr.employees.index', ['list' => $list, 'status' => $status, 'counts' => Employee::selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status')] + $this->options());
    }

    public function export(Request $request)
    {
        $sens = Gate::allows('hr.sensitive');
        $rows = Employee::with(['branch', 'department', 'supervisor'])->current()->orderBy('number')->get()->map(fn ($e) => array_merge(
            [$e->number, $e->name, $e->job_title, $e->department?->name, $e->branch?->name, $e->supervisor?->name, config("hr.employment_types.{$e->employment_type}"),
             $e->hire_date?->format('Y-m-d'), config("hr.statuses.{$e->status}.0"), $e->phone, $e->work_email],
            $sens ? [$e->kra_pin, $e->nssf_no, $e->shif_no, (float) $e->basic_salary] : []))->all();

        return SimpleSheet::download('staff-directory.xlsx', 'Staff', array_merge(['No', 'Name', 'Job title', 'Department', 'Branch', 'Supervisor', 'Type', 'Hired', 'Status', 'Phone', 'Work email'],
            $sens ? ['KRA PIN', 'NSSF', 'SHIF', 'Basic salary'] : []), $rows);
    }

    public function create(): View
    {
        return view('hr.employees.create', ['emp' => new Employee(['employment_type' => 'permanent', 'hire_date' => today(), 'is_resident' => true, 'on_payroll' => true, 'payment_method' => 'bank'])] + $this->options());
    }

    /** Employees from existing logins (users with no employee record). */
    public function fromUsers(Request $request): View
    {
        $linked = Employee::withoutGlobalScope(\App\Support\Scope\BranchScope::class)->whereNotNull('user_id')->pluck('user_id');
        $users = \App\Models\User::where('is_active', true)->where('is_platform_admin', false)->whereNotIn('id', $linked)->with('roles:id,name')->orderBy('first_name')->orderBy('last_name')->get();
        $branches = DB::table('user_branches')->join('branches', 'branches.id', '=', 'user_branches.branch_id')->whereIn('user_id', $users->pluck('id'))->get(['user_id', 'branches.code'])->groupBy('user_id');

        return view('hr.employees.from-users', ['users' => $users, 'userBranches' => $branches] + $this->options());
    }

    public function storeFromUsers(Request $request): RedirectResponse
    {
        $d = $request->validate(['users' => ['required', 'array', 'min:1', 'max:500'], 'users.*' => ['string', Rule::exists('users', 'id')],
            'hire_date' => ['required', 'date'], 'employment_type' => ['required', Rule::in(array_keys(config('hr.employment_types')))],
            'branch_id' => ['nullable', Rule::exists('branches', 'id')], 'department_id' => ['nullable', Rule::exists('departments', 'id')],
            'job_title' => ['nullable', 'string', 'max:120'], 'job_title_from_role' => ['nullable', 'boolean'], 'skip_probation' => ['nullable', 'boolean']],
            ['users.required' => 'Tick at least one user.']);
        $d['job_title_from_role'] = $request->boolean('job_title_from_role');
        $d['skip_probation'] = $request->boolean('skip_probation');
        $r = DB::transaction(fn () => $this->employees->createFromUsers($d['users'], $d, $request->user()));

        return redirect()->route('hr.employees.index')->with('status', count($r['created']) . ' employee record(s) created and linked to their logins. They are off payroll until salary and statutory details are filled in.'
            . ($r['skipped'] ? ' Skipped: ' . implode(', ', array_slice($r['skipped'], 0, 10)) . '.' : ''));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        $emp = $this->employees->create($data, $request->user());
        $msg = "{$emp->number} {$emp->name} created.";
        if (($data['login_mode'] ?? null) === 'create' && $emp->refresh()->user) {
            $msg .= ' Login ' . $emp->user->email . ' created.' . (filled($data['login_password'] ?? null) ? '' : ' ' . $this->sendSetPasswordLink($emp->user));
        }

        return redirect()->route('hr.employees.show', $emp)->with('status', $msg);
    }

    public function show(Request $request, Employee $employee, ?string $tab = null): View
    {
        $tab = $tab ?? $request->query('tab', 'overview');
        $tabs = self::TABS;
        if (! Gate::allows('hr.sensitive')) {
            unset($tabs['pay']);
        }
        if (! Gate::any(['payroll.payslips', 'payroll.view'])) {
            unset($tabs['payslips']);
        }
        if (! Gate::allows('comms.manage')) {
            unset($tabs['channels']);
        }
        abort_unless(isset($tabs[$tab]), 404);
        $employee->load(['branch', 'department', 'supervisor', 'user', 'contacts', 'reports:id,first_name,last_name,number,job_title,supervisor_id']);

        $data = ['emp' => $employee, 'tab' => $tab, 'tabs' => $tabs];
        $data += match ($tab) {
            'overview'   => ['users' => $this->linkableUsers($employee)],
            'history'    => ['events' => $employee->events()->with('creator')->get()],
            'pay'        => ['payItems' => $employee->payItems()->with('item')->orderByDesc('is_active')->orderBy('start_period')->get(),
                             'items' => PayItem::where('is_active', true)->where('is_system', false)->orderBy('sort')->get(),
                             'pending' => $employee->changeRequests()->where('status', 'pending')->with('requester')->first()],
            'leave'      => ['summary' => $this->leave->summary($employee), 'requests' => $employee->leaveRequests()->with('type')->latest('start_date')->limit(60)->get(),
                             'ledger' => \App\Models\LeaveLedger::where('employee_id', $employee->id)->where('year', $this->leave->year(today()))->with('type')->latest('created_at')->limit(80)->get(),
                             'types' => \App\Models\LeaveType::where('is_active', true)->orderBy('sort')->pluck('name', 'id')],
            'attendance' => ['records' => $employee->attendance()->where('date', '>=', today()->subDays(62))->orderByDesc('date')->get()],
            'documents'  => ['documents' => $employee->documents()->with('file')->orderBy('type')->get()],
            'skills'     => ['skills' => $employee->skills()->with(['skill', 'file'])->get(), 'catalogue' => Skill::orderBy('name')->pluck('name', 'id')],
            'channels'   => ['channels' => \App\Models\CommChannel::where('employee_id', $employee->id)->orWhere(fn ($q) => $q->whereNotNull('user_id')->where('user_id', $employee->user_id))->orderBy('kind')->get(),
                             'mailboxConnector' => app(\App\Integrations\IntegrationManager::class)->get('mailboxes'),
                             'waConnector' => app(\App\Integrations\IntegrationManager::class)->get('whatsapp')],
            'payslips'   => ['payslips' => $employee->payslips()->whereHas('run', fn ($q) => $q->whereIn('status', ['approved', 'paid']))->with('run')->latest()->limit(36)->get()],
        };

        return view('hr.employees.show', $data + $this->options());
    }

    public function edit(Employee $employee): View
    {
        return view('hr.employees.edit', ['emp' => $employee] + $this->options());
    }

    public function update(Request $request, Employee $employee): RedirectResponse
    {
        $this->employees->update($employee, $this->validated($request, $employee), $request->user());

        return redirect()->route('hr.employees.show', $employee)->with('status', 'Employee saved.');
    }

    public function createLogin(Request $request, Employee $employee): RedirectResponse
    {
        $d = $request->validate(['login_email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')], 'login_roles' => ['nullable', 'array'],
            'login_roles.*' => [Rule::exists('roles', 'id')], 'login_password' => ['nullable', 'string', \Illuminate\Validation\Rules\Password::defaults()]]);
        $user = DB::transaction(fn () => $this->employees->createLogin($employee, $d, $request->user()));

        return back()->with('status', "Login {$user->email} created and linked." . (filled($d['login_password'] ?? null) ? '' : ' ' . $this->sendSetPasswordLink($user)));
    }

    private function sendSetPasswordLink(User $user): string
    {
        try {
            $status = \Illuminate\Support\Facades\Password::sendResetLink(['email' => $user->email]);
        } catch (\Throwable $e) {
            report($e);

            return 'The set-password email could not be sent; use Users → reset password.';
        }
        if ($status === \Illuminate\Support\Facades\Password::RESET_LINK_SENT) {
            audit('user.reset_link_sent', "Sent set-password link to {$user->email}", $user);

            return "A set-password link was emailed to {$user->email}.";
        }

        return 'The set-password email could not be sent: ' . __($status);
    }

    public function linkUser(Request $request, Employee $employee): RedirectResponse
    {
        $id = $request->validate(['user_id' => ['nullable', Rule::exists('users', 'id')]])['user_id'] ?? null;
        $this->employees->linkUser($employee, $id ? User::find($id) : null, $request->user());

        return back()->with('status', $id ? 'Login linked.' : 'Login unlinked.');
    }

    /* ---------------- bank details ---------------- */

    public function bankRequest(Request $request, Employee $employee): RedirectResponse
    {
        $data = $request->validate([
            'payment_method' => ['required', Rule::in(['bank', 'mpesa', 'cash'])],
            'bank_name' => ['nullable', 'required_if:payment_method,bank', 'string', 'max:80'], 'bank_branch' => ['nullable', 'string', 'max:80'],
            'bank_code' => ['nullable', 'string', 'max:15'], 'account_no' => ['nullable', 'required_if:payment_method,bank', 'regex:/^[0-9A-Za-z\- ]{5,30}$/'],
            'account_name' => ['nullable', 'string', 'max:120'], 'mpesa_phone' => ['nullable', 'required_if:payment_method,mpesa', 'regex:/^\+?[0-9 ]{9,15}$/'],
        ]);
        $this->employees->requestBankChange($employee, $data, $request->user());

        return redirect()->route('hr.employees.show', [$employee, 'pay'])->with('status', $request->user()->is_platform_admin ? 'Payment details updated.' : 'Change sent for approval by a second person.');
    }

    public function bankDecide(Request $request, Employee $employee, EmployeeChangeRequest $change): RedirectResponse
    {
        abort_unless($change->employee_id === $employee->id, 404);
        $d = $request->validate(['decision' => ['required', Rule::in(['approve', 'reject'])], 'note' => ['nullable', 'string', 'max:255']]);
        $this->employees->decideBankChange($change, $d['decision'] === 'approve', $request->user(), $d['note'] ?? null);

        return back()->with('status', $d['decision'] === 'approve' ? 'Payment details changed.' : 'Change rejected.');
    }

    /* ---------------- lifecycle ---------------- */

    public function eventCreate(Request $request, Employee $employee): View
    {
        $type = $request->query('type', 'transfer');
        abort_unless(config("hr.events.{$type}"), 404);

        return view('hr.events.create', ['emp' => $employee, 'type' => $type, 'def' => config("hr.events.{$type}")] + $this->options());
    }

    public function eventStore(Request $request, Employee $employee): RedirectResponse
    {
        $type = $request->validate(['type' => ['required', Rule::in(array_keys(config('hr.events')))]])['type'];
        $rules = ['effective_date' => ['required', 'date'], 'reason' => ['required', 'string', 'max:2000'], 'file' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,doc,docx']];
        foreach (config("hr.events.{$type}.fields") as $f) {
            $rules["to.{$f}"] = match (config("hr.event_fields.{$f}")) {
                'date' => ['nullable', 'date'], 'money' => ['nullable', 'numeric', 'min:0', 'max:100000000'], 'branch' => ['nullable', Rule::exists('branches', 'id')],
                'department' => ['nullable', Rule::exists('departments', 'id')], 'employee' => ['nullable', Rule::exists('employees', 'id'), Rule::notIn([$employee->id])],
                'employment_type' => ['nullable', Rule::in(array_keys(config('hr.employment_types')))], 'exit_reason' => ['nullable', Rule::in(array_keys(config('hr.exit_reasons')))],
                default => ['nullable', 'string', 'max:120'],
            };
        }
        if (in_array($type, ['notice', 'exit'], true)) {
            $rules['to.exit_reason'][] = 'required';
            if ($type === 'notice') {
                $rules['to.exit_date'][] = 'required';
            }
        }
        $d = $request->validate($rules);
        $event = $this->employees->raiseEvent($employee, $type, $d['effective_date'], $d['to'] ?? [], $d['reason'], $request->file('file'), $request->user());

        return redirect()->route('hr.events.show', $event)->with('status', "{$event->number} " . ($event->status === 'approved' ? 'approved.' : 'sent for approval.'));
    }

    public function eventShow(EmployeeEvent $event): View
    {
        return view('hr.events.show', ['event' => $event->load(['employee', 'creator', 'evidence'])] + $this->options());
    }

    public function events(Request $request): View
    {
        return view('hr.events.index', ['events' => EmployeeEvent::with(['employee:id,number,first_name,last_name', 'creator'])->where('type', '!=', 'hire')
            ->when($request->query('status', 'open') === 'open', fn ($q) => $q->where(fn ($w) => $w->whereIn('status', ['draft', 'pending'])->orWhere(fn ($x) => $x->where('status', 'approved')->whereNull('applied_at'))))
            ->latest()->limit(400)->get(), 'status' => $request->query('status', 'open')]);
    }

    /* ---------------- contacts, documents, skills ---------------- */

    public function contactStore(Request $request, Employee $employee): RedirectResponse
    {
        $employee->contacts()->create($this->contactRules($request));

        return redirect()->route('hr.employees.show', $employee)->with('status', 'Contact added.');
    }

    public function contactUpdate(Request $request, Employee $employee, EmployeeContact $contact): RedirectResponse
    {
        abort_unless($contact->employee_id === $employee->id, 404);
        $contact->update($this->contactRules($request));

        return back()->with('status', 'Contact saved.');
    }

    public function contactDestroy(Employee $employee, EmployeeContact $contact): RedirectResponse
    {
        abort_unless($contact->employee_id === $employee->id, 404);
        $contact->delete();

        return back()->with('status', 'Contact removed.');
    }

    public function documentStore(Request $request, Employee $employee, EvidenceService $evidence): RedirectResponse
    {
        $d = $request->validate(['type' => ['required', Rule::in(array_keys(config('hr.document_types')))], 'title' => ['nullable', 'string', 'max:150'],
            'reference' => ['nullable', 'string', 'max:60'], 'issued_on' => ['nullable', 'date'], 'expires_on' => ['nullable', 'date', 'after_or_equal:issued_on'],
            'file' => ['required', 'file', 'max:15360', 'mimes:pdf,jpg,jpeg,png,doc,docx,xlsx']]);
        $file = $evidence->store($request->file('file'), 'hr_document', $employee, $request->user());
        $employee->documents()->create(['type' => $d['type'], 'title' => $d['title'] ?: config("hr.document_types.{$d['type']}"), 'reference' => $d['reference'] ?? null,
            'issued_on' => $d['issued_on'] ?? null, 'expires_on' => $d['expires_on'] ?? null, 'evidence_file_id' => $file->id,
            'is_confidential' => in_array($d['type'], config('hr.confidential_documents', []), true), 'created_by' => $request->user()->id]);

        return redirect()->route('hr.employees.show', [$employee, 'documents'])->with('status', 'Document stored.');
    }

    public function documentDestroy(Request $request, Employee $employee, EmployeeDocument $document, EvidenceService $evidence): RedirectResponse
    {
        abort_unless($document->employee_id === $employee->id, 404);
        $reason = $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'];
        if ($document->file) {
            $evidence->void($document->file, $reason, $request->user());
        }
        $document->delete();

        return back()->with('status', 'Document removed (file voided, kept for retention).');
    }

    public function documentFile(Request $request, Employee $employee, EmployeeDocument $document, EvidenceService $evidence)
    {
        abort_unless($document->employee_id === $employee->id && $document->file, 404);
        abort_if($document->is_confidential && ! Gate::allows('hr.sensitive'), 403, 'Confidential HR document.');

        return $evidence->response($request, $document->file);
    }

    public function skillStore(Request $request, Employee $employee, EvidenceService $evidence): RedirectResponse
    {
        $d = $request->validate(['skill_id' => ['nullable', Rule::exists('skills', 'id')], 'new_skill' => ['nullable', 'required_without:skill_id', 'string', 'max:120'],
            'level' => ['required', 'integer', 'between:1,4'], 'certificate_no' => ['nullable', 'string', 'max:60'], 'certified_on' => ['nullable', 'date'],
            'expires_on' => ['nullable', 'date'], 'file' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png']]);
        $skillId = $d['skill_id'] ?? Skill::firstOrCreate(['name' => trim($d['new_skill'])])->id;
        $es = EmployeeSkill::updateOrCreate(['employee_id' => $employee->id, 'skill_id' => $skillId], array_intersect_key($d, array_flip(['level', 'certificate_no', 'certified_on', 'expires_on']))
            + ['verified_by' => $request->user()->id]);
        if ($request->file('file')) {
            $es->forceFill(['evidence_file_id' => $evidence->store($request->file('file'), 'hr_skill', $employee, $request->user())->id])->save();
        }

        return redirect()->route('hr.employees.show', [$employee, 'skills'])->with('status', 'Skill recorded.');
    }

    public function skillDestroy(Employee $employee, EmployeeSkill $skill): RedirectResponse
    {
        abort_unless($skill->employee_id === $employee->id, 404);
        $skill->delete();

        return back()->with('status', 'Skill removed.');
    }

    public function skillFile(Request $request, Employee $employee, EmployeeSkill $skill, EvidenceService $evidence)
    {
        abort_unless($skill->employee_id === $employee->id && $skill->file, 404);

        return $evidence->response($request, $skill->file);
    }

    public function eventFile(Request $request, EmployeeEvent $event, EvidenceService $evidence)
    {
        abort_unless($event->evidence, 404);

        return $evidence->response($request, $event->evidence);
    }

    public function skills(Request $request): View
    {
        return view('hr.skills', ['matrix' => EmployeeSkill::with(['employee:id,number,first_name,last_name,branch_id,status', 'employee.branch:id,name', 'skill'])
            ->whereHas('employee', fn ($q) => $q->current())->when($request->query('skill'), fn ($q, $s) => $q->where('skill_id', $s))->get(),
            'catalogue' => Skill::withCount('holders')->orderBy('category')->orderBy('name')->get(), 'skill' => $request->query('skill')]);
    }

    /* ---------------- helpers ---------------- */

    private function contactRules(Request $request): array
    {
        $d = $request->validate(['name' => ['required', 'string', 'max:150'], 'relationship' => ['required', Rule::in(array_keys(config('hr.relationships')))],
            'phone' => ['nullable', 'regex:/^\+?[0-9 ]{7,20}$/'], 'email' => ['nullable', 'email', 'max:150'], 'is_emergency' => ['nullable', 'boolean'],
            'is_beneficiary' => ['nullable', 'boolean'], 'benefit_share' => ['nullable', 'numeric', 'between:0,100']]);

        return $d + ['is_emergency' => $request->boolean('is_emergency'), 'is_beneficiary' => $request->boolean('is_beneficiary')];
    }

    private function validated(Request $request, ?Employee $emp): array
    {
        $rules = [
            'first_name' => ['required', 'string', 'max:60'], 'middle_name' => ['nullable', 'string', 'max:60'], 'last_name' => ['required', 'string', 'max:60'],
            'sex' => ['nullable', Rule::in(['male', 'female'])], 'phone' => ['nullable', 'regex:/^\+?[0-9 ]{7,20}$/'],
            'personal_email' => ['nullable', 'email', 'max:150'], 'work_email' => ['nullable', 'email', 'max:150'], 'address' => ['nullable', 'string', 'max:255'],
            'job_title' => ['nullable', 'string', 'max:120'], 'grade' => ['nullable', 'string', 'max:30'],
            'employment_type' => ['required', Rule::in(array_keys(config('hr.employment_types')))],
            'probation_end' => ['nullable', 'date'], 'contract_end' => ['nullable', 'date', 'required_if:employment_type,contract'], 'notes' => ['nullable', 'string', 'max:4000'],
        ];
        if (! $emp) {
            $rules += ['number' => ['nullable', 'string', 'max:20', 'unique:employees,number'], 'hire_date' => ['required', 'date'],
                'branch_id' => ['nullable', Rule::exists('branches', 'id')], 'department_id' => ['nullable', Rule::exists('departments', 'id')],
                'supervisor_id' => ['nullable', Rule::exists('employees', 'id')],
                'login_mode' => ['nullable', Rule::in(['none', 'link', 'create'])],
                'user_id' => ['nullable', 'required_if:login_mode,link', Rule::exists('users', 'id'), 'unique:employees,user_id'],
                'login_email' => ['nullable', 'required_if:login_mode,create', 'email', 'max:150', Rule::unique('users', 'email')],
                'login_roles' => ['nullable', 'array'], 'login_roles.*' => [Rule::exists('roles', 'id')],
                'login_password' => ['nullable', 'string', \Illuminate\Validation\Rules\Password::defaults()],
                'skip_probation' => ['nullable', 'boolean']];
        }
        if (Gate::allows('hr.sensitive')) {
            $rules += [
                'national_id' => ['nullable', 'string', 'max:20'], 'kra_pin' => ['nullable', 'regex:/^[AP]\d{9}[A-Z]$/i', Rule::unique('employees', 'kra_pin')->ignore($emp?->id)],
                'nssf_no' => ['nullable', 'string', 'max:20'], 'shif_no' => ['nullable', 'string', 'max:20'], 'date_of_birth' => ['nullable', 'date', 'before:-15 years'],
                'is_resident' => ['nullable', 'boolean'], 'disability_exempt' => ['nullable', 'boolean'], 'disability_cert_expiry' => ['nullable', 'date'],
                'nssf_exempt' => ['nullable', 'boolean'], 'nssf_tier2_contracted_out' => ['nullable', 'boolean'], 'on_payroll' => ['nullable', 'boolean'],
            ];
            if (! $emp) {
                $rules += ['basic_salary' => ['required', 'numeric', 'min:0', 'max:100000000'], 'payment_method' => ['required', Rule::in(['bank', 'mpesa', 'cash'])],
                    'bank_name' => ['nullable', 'string', 'max:80'], 'bank_branch' => ['nullable', 'string', 'max:80'], 'bank_code' => ['nullable', 'string', 'max:15'],
                    'account_no' => ['nullable', 'regex:/^[0-9A-Za-z\- ]{5,30}$/'], 'account_name' => ['nullable', 'string', 'max:120'], 'mpesa_phone' => ['nullable', 'regex:/^\+?[0-9 ]{9,15}$/']];
            }
        }
        $d = $request->validate($rules, ['kra_pin.regex' => 'KRA PIN looks like A012345678Z.', 'date_of_birth.before' => 'Check the date of birth (Employment Act: no child labour).']);
        foreach (['is_resident', 'disability_exempt', 'nssf_exempt', 'nssf_tier2_contracted_out', 'on_payroll', 'skip_probation'] as $b) {
            if ($request->has($b)) {
                $d[$b] = $request->boolean($b);
            }
        }

        return $d;
    }

    private function linkableUsers(Employee $emp): \Illuminate\Support\Collection
    {
        $taken = Employee::whereNotNull('user_id')->whereKeyNot($emp->id)->pluck('user_id');

        return User::where('is_active', true)->whereNotIn('id', $taken)->orderBy('first_name')->get()->mapWithKeys(fn ($u) => [$u->id => $u->name . ' — ' . $u->email]);
    }

    private function options(): array
    {
        return [
            'branches'    => Branch::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'departments' => Department::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'staff'       => Employee::current()->orderBy('first_name')->get(['id', 'first_name', 'middle_name', 'last_name', 'number'])->mapWithKeys(fn ($e) => [$e->id => "{$e->name} ({$e->number})"]),
        ];
    }
}
