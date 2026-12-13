<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollRun extends Model
{
    use Auditable, HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        $c = ['pay_date' => 'date', 'calculated_at' => 'datetime', 'paid_at' => 'datetime', 'employees_count' => 'integer', 'warnings_count' => 'integer'];
        foreach (['gross', 'paye', 'nssf_ee', 'nssf_er', 'shif', 'ahl_ee', 'ahl_er', 'nita', 'other_deductions', 'net', 'employer_cost'] as $k) {
            $c['total_' . $k] = 'decimal:2';
        }

        return $c;
    }

    public function payslips(): HasMany { return $this->hasMany(Payslip::class); }
    public function inputs(): HasMany { return $this->hasMany(PayrollInput::class); }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }

    public function periodLabel(): string { return \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $this->period . '-01')->format('F Y'); }
    public function periodStart(): \Illuminate\Support\Carbon { return \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $this->period . '-01')->startOfDay(); }
    public function periodEnd(): \Illuminate\Support\Carbon { return $this->periodStart()->endOfMonth(); }
    public function isEditable(): bool { return $this->status === 'draft'; }

    public function statusBadge(): string
    {
        [$l, $t] = match ($this->status) { 'pending' => ['Pending approval', 'warning'], 'approved' => ['Approved', 'info'], 'paid' => ['Paid', 'success'],
            'cancelled' => ['Cancelled', ''], default => ['Draft', ''] };

        return '<span class="badge' . ($t ? ' badge-' . $t : '') . '">' . e($l) . '</span>';
    }

    public function getAuditLabel(): string { return "Payroll {$this->number} ({$this->period})"; }
}
