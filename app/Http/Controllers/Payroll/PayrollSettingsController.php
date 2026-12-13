<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\EmployeePayItem;
use App\Models\PayItem;
use App\Models\StatutoryTable;
use App\Services\Payroll\PayrollCalculator;
use App\Services\Payroll\StatutoryTables;
use App\Services\Settings\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** M021 setup: pay items, effective-dated statutory tables (with a calculator check), employer numbers, recurring items per employee. */
class PayrollSettingsController extends Controller
{
    public function index(Request $request): View
    {
        $gross = (float) $request->query('gross', 100000);
        $tables = StatutoryTables::for(now()->endOfMonth());
        $check = (new PayrollCalculator($tables))->calculate([['code' => 'BASIC', 'kind' => 'earning', 'amount' => $gross]]);

        return view('payroll.settings', ['items' => PayItem::orderBy('sort')->get(), 'tables' => StatutoryTable::with('creator')->orderBy('code')->orderByDesc('effective_from')->get()->groupBy('code'),
            'current' => $tables['_rows'], 'settings' => app(SettingsService::class)->group('payroll'), 'gross' => $gross, 'check' => $check]);
    }

    public function settingsSave(Request $request, SettingsService $settings): RedirectResponse
    {
        $d = $request->validate(['employer_nssf_no' => ['nullable', 'string', 'max:30'], 'employer_shif_no' => ['nullable', 'string', 'max:30'], 'employer_nita_no' => ['nullable', 'string', 'max:30'],
            'pay_day' => ['required', 'integer', 'between:1,31'], 'payslip_note' => ['nullable', 'string', 'max:500']]);
        $settings->set('payroll', $d + ['email_payslips' => $request->boolean('email_payslips')], $request->user()->id);

        return back()->with('status', 'Payroll settings saved.');
    }

    public function itemSave(Request $request, ?PayItem $item = null): RedirectResponse
    {
        if ($item?->is_system) {
            $d = $request->validate(['name' => ['required', 'string', 'max:80']]);
        } else {
            $d = $request->validate(['code' => ['required', 'alpha_dash', 'max:20', Rule::unique('pay_items', 'code')->ignore($item?->id)], 'name' => ['required', 'string', 'max:80'],
                'kind' => ['required', Rule::in(['earning', 'deduction'])], 'tax_treatment' => ['nullable', Rule::in(['pension', 'mortgage', 'prmf', 'insurance'])],
                'calc' => ['required', Rule::in(['fixed', 'percent'])], 'remit_to' => ['nullable', 'string', 'max:120'], 'sort' => ['nullable', 'integer', 'between:0,999']]);
            foreach (['taxable', 'cash', 'statutory_base', 'deduct_from_pay', 'is_loan'] as $b) {
                $d[$b] = $request->boolean($b);
            }
            $d['code'] = strtoupper($d['code']);
            if ($d['kind'] === 'earning') {
                $d['tax_treatment'] = null;
                $d['is_loan'] = false;
            }
        }
        $d['is_active'] = $request->boolean('is_active', true);
        $item?->exists ? $item->update($d) : PayItem::create($d);

        return redirect()->route('payroll.settings')->with('status', 'Pay item saved.');
    }

    public function itemUpdate(Request $request, PayItem $item): RedirectResponse
    {
        return $this->itemSave($request, $item);
    }

    public function tableStore(Request $request): RedirectResponse
    {
        $d = $request->validate(['code' => ['required', Rule::in(array_keys(StatutoryTables::CODES))], 'effective_from' => ['required', 'date'], 'source' => ['required', 'string', 'max:255']]);
        if (StatutoryTable::where('code', $d['code'])->whereDate('effective_from', $d['effective_from'])->exists()) {
            return back()->withErrors(['effective_from' => 'A table for that date already exists. Use a different start date.'])->withInput();
        }
        $data = StatutoryTables::validate($d['code'], $request->input('data', []));
        StatutoryTable::create(['code' => $d['code'], 'effective_from' => $d['effective_from'], 'data' => $data, 'source' => $d['source'], 'created_by' => $request->user()->id]);

        return redirect()->route('payroll.settings')->with('status', strtoupper($d['code']) . ' table from ' . $d['effective_from'] . ' saved. Runs for periods ending on or after that date use it.');
    }

    /* ---------------- recurring items on an employee ---------------- */

    public function employeeItemStore(Request $request, Employee $employee): RedirectResponse
    {
        $d = $this->employeeItemRules($request);
        $employee->payItems()->create($d + ['created_by' => $request->user()->id]);

        return redirect()->route('hr.employees.show', [$employee, 'pay'])->with('status', 'Pay item added.');
    }

    public function employeeItemUpdate(Request $request, Employee $employee, EmployeePayItem $epi): RedirectResponse
    {
        abort_unless($epi->employee_id === $employee->id, 404);
        $epi->update($this->employeeItemRules($request, $epi));

        return back()->with('status', 'Pay item saved.');
    }

    private function employeeItemRules(Request $request, ?EmployeePayItem $epi = null): array
    {
        $d = $request->validate(['pay_item_id' => [$epi ? 'nullable' : 'required', Rule::exists('pay_items', 'id')->where('is_system', false)],
            'amount' => ['required', 'numeric', 'min:0', 'max:100000000'], 'start_period' => ['required', 'date_format:Y-m'],
            'end_period' => ['nullable', 'date_format:Y-m', 'after_or_equal:start_period'], 'balance' => ['nullable', 'numeric', 'min:0'],
            'reference' => ['nullable', 'string', 'max:60']]);
        $d['is_active'] = $request->boolean('is_active', true);
        if ($epi) {
            unset($d['pay_item_id']);
        }

        return $d;
    }
}
