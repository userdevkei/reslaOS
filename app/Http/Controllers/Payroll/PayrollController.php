<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\PayItem;
use App\Models\PayrollInput;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Services\Payroll\PayrollExports;
use App\Services\Payroll\PayrollService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** M021 payroll runs, inputs, payslips, payment files, statutory worksheets. */
class PayrollController extends Controller
{
    public function __construct(private PayrollService $payroll, private PayrollExports $exports) {}

    public function index(): View
    {
        return view('payroll.index', ['runs' => PayrollRun::with('branch:id,name')->orderByDesc('period')->orderByDesc('created_at')->limit(120)->get(),
            'branches' => Branch::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'nextPeriod' => (PayrollRun::where('type', 'regular')->where('status', '!=', 'cancelled')->max('period') ? Carbon::createFromFormat('Y-m-d', PayrollRun::where('type', 'regular')->where('status', '!=', 'cancelled')->max('period') . '-01')->addMonth() : now())->format('Y-m'),
            'periods' => PayrollRun::whereIn('status', ['approved', 'paid'])->distinct()->orderByDesc('period')->pluck('period')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate(['period' => ['required', 'date_format:Y-m'], 'type' => ['required', Rule::in(['regular', 'supplementary'])],
            'branch_id' => ['nullable', Rule::exists('branches', 'id')], 'pay_date' => ['required', 'date'], 'notes' => ['nullable', 'string', 'max:500']]);
        $run = $this->payroll->createRun($d, $request->user());
        $this->payroll->calculate($run, $request->user());

        return redirect()->route('payroll.show', $run)->with('status', "{$run->number} created and calculated. Review, add inputs, recalculate, then submit.");
    }

    public function show(PayrollRun $run): View
    {
        $slips = $run->payslips()->with('employee:id,number,first_name,middle_name,last_name,department_id,payment_method')->get()->sortBy(fn ($p) => $p->snapshot['number'] ?? '')->values();
        $prevRun = PayrollRun::where('type', 'regular')->whereIn('status', ['approved', 'paid'])->where('period', '<', $run->period)->orderByDesc('period')->first();
        $prev = $prevRun ? Payslip::where('payroll_run_id', $prevRun->id)->get(['employee_id', 'gross', 'net_pay'])->keyBy('employee_id') : collect();

        return view('payroll.show', ['run' => $run->load(['branch', 'creator']), 'slips' => $slips, 'prev' => $prev, 'prevRun' => $prevRun,
            'inputs' => $run->inputs()->with(['employee:id,number,first_name,last_name', 'item:id,code,name,kind'])->latest()->get(),
            'items' => PayItem::where('is_active', true)->where(fn ($q) => $q->where('is_system', false)->orWhereIn('code', ['OVERTIME', 'COMMISSION', 'ABSENCE']))->orderBy('sort')->get(),
            'staff' => Employee::where('on_payroll', true)->current()->when($run->branch_id, fn ($q) => $q->where('branch_id', $run->branch_id))->orderBy('first_name')->get()->mapWithKeys(fn ($e) => [$e->id => "{$e->name} ({$e->number})"]),
            'summary' => $this->exports->summary($run)]);
    }

    public function calculate(Request $request, PayrollRun $run): RedirectResponse
    {
        $run = $this->payroll->calculate($run, $request->user());

        return back()->with('status', "Recalculated: {$run->employees_count} employees, net KES " . number_format((float) $run->total_net, 2) . ($run->warnings_count ? " — {$run->warnings_count} with warnings." : '.'));
    }

    public function inputStore(Request $request, PayrollRun $run): RedirectResponse
    {
        $this->payroll->addInput($run, $request->validate(['employee_id' => ['required', Rule::exists('employees', 'id')], 'pay_item_id' => ['required', Rule::exists('pay_items', 'id')],
            'amount' => ['required', 'numeric', 'between:-100000000,100000000', 'not_in:0'], 'note' => ['nullable', 'string', 'max:255']]), $request->user());

        return back()->with('status', 'Input added. Recalculate to apply it.');
    }

    public function inputDestroy(PayrollRun $run, PayrollInput $input): RedirectResponse
    {
        abort_unless($input->payroll_run_id === $run->id && $run->isEditable(), 404);
        $input->delete();
        $run->forceFill(['calculated_at' => null])->save();   // forces a recalculation before submit

        return back()->with('status', 'Input removed. Recalculate to apply.');
    }

    public function inputsTemplate(PayrollRun $run)
    {
        return $this->payroll->inputsTemplate($run);
    }

    public function inputsImport(Request $request, PayrollRun $run): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:10240', 'mimes:xlsx,xls,csv,txt']]);
        $r = $this->payroll->importInputs($run, $request->file('file'), $request->user());
        if ($r['errors']) {
            return back()->with('import_errors', $r['errors'])->withErrors(['file' => count($r['errors']) . ' row(s) have errors — nothing was imported.']);
        }

        return back()->with('status', "{$r['saved']} input(s) imported. Recalculate to apply.");
    }

    public function pay(Request $request, PayrollRun $run): RedirectResponse
    {
        $this->payroll->markPaid($run, $request->validate(['reference' => ['required', 'string', 'max:120']])['reference'], $request->user());

        return back()->with('status', 'Payroll marked paid.' . (setting('payroll.email_payslips', true) ? ' Payslips are being emailed.' : ''));
    }

    /* ---------------- payslips ---------------- */

    public function payslip(Request $request, Payslip $payslip): View
    {
        $this->authorizeSlip($request, $payslip);

        return view('payroll.payslip', ['p' => $payslip->load(['lines', 'run', 'employee']), 'intact' => ! $payslip->hash || hash_equals($payslip->hash, $payslip->computeHash())]);
    }

    public function payslipPdf(Request $request, Payslip $payslip)
    {
        $this->authorizeSlip($request, $payslip);

        return $this->exports->payslipPdf(collect([$payslip]), 'payslip-' . ($payslip->snapshot['number'] ?? '') . "-{$payslip->run->period}.pdf");
    }

    public function payslipsPdf(PayrollRun $run)
    {
        return $this->exports->payslipPdf($run->payslips()->get()->sortBy(fn ($p) => $p->snapshot['number'] ?? '')->values(), "payslips-{$run->number}.pdf");
    }

    public function export(PayrollRun $run, string $what)
    {
        abort_if(in_array($what, ['bank', 'mpesa'], true) && ! Gate::allows('payroll.pay'), 403);
        abort_if(in_array($what, ['bank', 'mpesa'], true) && ! in_array($run->status, ['approved', 'paid'], true), 422, 'Payment files are available once the run is approved.');

        return match ($what) {
            'bank' => $this->exports->bank($run), 'mpesa' => $this->exports->mpesa($run), 'register' => $this->exports->register($run),
            'deductions' => $this->exports->remittances($run), default => abort(404),
        };
    }

    public function statutory(Request $request, string $what)
    {
        $period = $request->validate(['period' => ['required', 'date_format:Y-m']])['period'];

        return match ($what) {
            'p10' => $this->exports->p10($period), 'nssf' => $this->exports->nssf($period), 'shif' => $this->exports->shif($period), 'ahl' => $this->exports->ahl($period), default => abort(404),
        };
    }

    public function p9(Request $request, Employee $employee)
    {
        return $this->exports->p9($employee, (int) $request->validate(['year' => ['required', 'integer', 'between:2000,2100']])['year']);
    }

    private function authorizeSlip(Request $request, Payslip $p): void
    {
        $own = $p->employee_id === $request->user()->employee?->id && in_array($p->run->status, ['approved', 'paid'], true);
        abort_unless($own || Gate::allows('payroll.payslips'), 403);
    }
}
