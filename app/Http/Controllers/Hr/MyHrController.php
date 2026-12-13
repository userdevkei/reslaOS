<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\Payslip;
use App\Services\Hr\LeaveService;
use App\Services\Payroll\PayrollExports;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M019 self-service: my record, my leave, my payslips and P9 — for any login linked to an employee. */
class MyHrController extends Controller
{
    public function index(Request $request, LeaveService $leave): View
    {
        $emp = $request->user()->employee;
        abort_unless($emp, 404, 'Your login is not linked to an employee record. Ask HR to link it.');
        $emp->load(['branch', 'department', 'supervisor', 'contacts']);

        return view('hr.my', ['emp' => $emp, 'summary' => $leave->summary($emp),
            'requests' => $emp->leaveRequests()->with('type')->latest('start_date')->limit(20)->get(),
            'payslips' => $emp->payslips()->whereHas('run', fn ($q) => $q->whereIn('status', ['approved', 'paid']))->with('run')->latest()->limit(24)->get(),
            'team' => $emp->reports()->current()->get(), 'years' => range((int) now()->year, max((int) now()->year - 5, (int) $emp->hire_date->year))]);
    }

    public function payslip(Request $request, Payslip $payslip, PayrollExports $exports)
    {
        abort_unless($payslip->employee_id === $request->user()->employee?->id && in_array($payslip->run->status, ['approved', 'paid'], true), 404);

        return $exports->payslipPdf(collect([$payslip]), "payslip-{$payslip->run->period}.pdf");
    }

    public function p9(Request $request, int $year, PayrollExports $exports)
    {
        $emp = $request->user()->employee;
        abort_unless($emp, 404);

        return $exports->p9($emp, $year);
    }
}
