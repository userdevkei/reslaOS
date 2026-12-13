<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payslip extends Model
{
    use Auditable, HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        $c = ['snapshot' => 'array', 'warnings' => 'array', 'emailed_at' => 'datetime', 'days_payable' => 'decimal:2', 'days_absent' => 'decimal:2', 'overtime_hours' => 'decimal:2'];
        foreach (['basic', 'gross', 'non_cash', 'taxable_pay', 'tax_before_relief', 'personal_relief', 'insurance_relief', 'paye', 'nssf_ee_t1', 'nssf_ee_t2', 'nssf_er_t1',
                  'nssf_er_t2', 'shif', 'ahl_ee', 'ahl_er', 'nita', 'pension_allowable', 'other_deductions', 'total_deductions', 'net_pay', 'employer_cost'] as $k) {
            $c[$k] = 'decimal:2';
        }

        return $c;
    }

    public function run(): BelongsTo { return $this->belongsTo(PayrollRun::class, 'payroll_run_id'); }
    public function employee(): BelongsTo { return $this->belongsTo(Employee::class)->withTrashed(); }
    public function lines(): HasMany { return $this->hasMany(PayslipLine::class)->orderBy('sort')->orderBy('code'); }

    public function nssfEmployee(): float { return (float) $this->nssf_ee_t1 + (float) $this->nssf_ee_t2; }
    public function nssfEmployer(): float { return (float) $this->nssf_er_t1 + (float) $this->nssf_er_t2; }

    /** Tamper evidence: recomputed on view and compared with the hash stored at approval. */
    public function computeHash(): string
    {
        $fig = collect($this->only(['employee_id', 'basic', 'gross', 'taxable_pay', 'paye', 'nssf_ee_t1', 'nssf_ee_t2', 'shif', 'ahl_ee', 'total_deductions', 'net_pay']))
            ->map(fn ($v) => (string) $v)->all();
        $lines = $this->lines()->get(['code', 'kind', 'amount'])->map(fn ($l) => $l->code . '|' . $l->kind . '|' . $l->amount)->sort()->values()->all();

        return hash('sha256', json_encode([$this->payroll_run_id, $fig, $lines]));
    }

    public function getAuditLabel(): string { return 'Payslip ' . ($this->snapshot['number'] ?? $this->employee_id) . ' ' . ($this->run?->period ?? ''); }
}
