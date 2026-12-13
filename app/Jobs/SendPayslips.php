<?php

namespace App\Jobs;

use App\Mail\PayslipMail;
use App\Models\Payslip;
use App\Models\PayrollRun;
use App\Services\Payroll\PayrollExports;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;

/**
 * M021: email each payslip of a paid run (50 per job, re-queues itself). The PDF is password-protected with the
 * employee's KRA PIN in capitals; employees without a PIN or an email address are skipped (they use My HR).
 */
class SendPayslips implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public string $runId) {}

    public function handle(PayrollExports $exports): void
    {
        $run = PayrollRun::find($this->runId);
        if (! $run || $run->status !== 'paid') {
            return;
        }
        $batch = Payslip::where('payroll_run_id', $run->id)->whereNull('emailed_at')->with(['employee.user', 'lines', 'run'])->limit(50)->get();
        foreach ($batch as $p) {
            $e = $p->employee;
            $to = $e->work_email ?: ($e->user?->email ?: $e->personal_email);
            if (! $to || ! $e->kra_pin) {
                $p->forceFill(['emailed_at' => now()])->save();   // nothing to send; mark so the batch moves on
                continue;
            }
            $file = "payslip-{$e->number}-{$run->period}.pdf";
            $pdf  = $exports->payslipPdf(collect([$p]), $file, strtoupper($e->kra_pin), false);
            Mail::to($to)->send(new PayslipMail($e->first_name, $run->periodLabel(), $pdf, $file));
            $p->forceFill(['emailed_at' => now()])->save();
        }
        if ($batch->count() === 50) {
            self::dispatch($this->runId)->delay(now()->addSeconds(10));
        }
    }
}
