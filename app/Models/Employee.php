<?php

namespace App\Models;

use App\Models\Concerns\BranchScoped;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * M019 employee master. Sensitive columns (national_id, account_no) are encrypted at rest; those plus salary,
 * date of birth and M-Pesa number are redacted in the audit trail and shown only to holders of hr.sensitive.
 *
 * @property-read string $name
 */
class Employee extends Model
{
    use Auditable, HasStringId, SoftDeletes, BranchScoped;

    protected $guarded = ['id'];

    protected array $auditRedact = ['national_id', 'account_no', 'basic_salary', 'mpesa_phone', 'date_of_birth', 'bank_code'];

    /** Fields only hr.sensitive may see or change. */
    public const SENSITIVE = ['national_id', 'kra_pin', 'nssf_no', 'shif_no', 'date_of_birth', 'basic_salary', 'payment_method', 'bank_name', 'bank_branch',
                              'bank_code', 'account_no', 'account_name', 'mpesa_phone', 'is_resident', 'disability_exempt', 'disability_cert_expiry',
                              'nssf_exempt', 'nssf_tier2_contracted_out', 'on_payroll'];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date', 'hire_date' => 'date', 'probation_end' => 'date', 'confirmed_on' => 'date', 'contract_end' => 'date',
            'exit_date' => 'date', 'disability_cert_expiry' => 'date', 'basic_salary' => 'decimal:2',
            'national_id' => 'encrypted', 'account_no' => 'encrypted',
            'on_payroll' => 'boolean', 'is_resident' => 'boolean', 'disability_exempt' => 'boolean', 'nssf_exempt' => 'boolean', 'nssf_tier2_contracted_out' => 'boolean',
        ];
    }

    /* ---------- relations ---------- */

    public function user(): BelongsTo { return $this->belongsTo(User::class)->withTrashed(); }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function department(): BelongsTo { return $this->belongsTo(Department::class); }
    public function supervisor(): BelongsTo { return $this->belongsTo(self::class, 'supervisor_id'); }
    public function reports(): HasMany { return $this->hasMany(self::class, 'supervisor_id'); }
    public function contacts(): HasMany { return $this->hasMany(EmployeeContact::class); }
    public function events(): HasMany { return $this->hasMany(EmployeeEvent::class)->latest('effective_date'); }
    public function documents(): HasMany { return $this->hasMany(EmployeeDocument::class); }
    public function skills(): HasMany { return $this->hasMany(EmployeeSkill::class); }
    public function leaveRequests(): HasMany { return $this->hasMany(LeaveRequest::class); }
    public function attendance(): HasMany { return $this->hasMany(AttendanceRecord::class); }
    public function payItems(): HasMany { return $this->hasMany(EmployeePayItem::class); }
    public function payslips(): HasMany { return $this->hasMany(Payslip::class); }
    public function changeRequests(): HasMany { return $this->hasMany(EmployeeChangeRequest::class); }
    public function photo(): BelongsTo { return $this->belongsTo(EvidenceFile::class, 'photo_file_id'); }

    /* ---------- scopes & attributes ---------- */

    public function scopeCurrent(Builder $q): Builder { return $q->where('status', '!=', 'exited'); }

    protected function name(): Attribute
    {
        return Attribute::get(fn () => trim(implode(' ', array_filter([$this->first_name, $this->middle_name, $this->last_name]))));
    }

    public function statusBadge(): string
    {
        [$label, $tone] = config("hr.statuses.{$this->status}", [ucfirst((string) $this->status), '']);

        return '<span class="badge' . ($tone ? ' badge-' . $tone : '') . '">' . e($label) . '</span>';
    }

    public function serviceLabel(?\DateTimeInterface $at = null): string
    {
        if (! $this->hire_date) {
            return '—';
        }
        $end  = $this->exit_date && (! $at || $this->exit_date->lt($at)) ? $this->exit_date : ($at ? \Illuminate\Support\Carbon::parse($at) : now());
        $diff = $this->hire_date->diff($end);

        return trim(($diff->y ? $diff->y . ' yr ' : '') . $diff->m . ' mo');
    }

    public function serviceMonths(?\DateTimeInterface $at = null): int
    {
        return $this->hire_date ? (int) $this->hire_date->diffInMonths($at ?? now()) : 0;
    }

    public function maskedAccount(): ?string
    {
        $a = (string) $this->account_no;

        return $a === '' ? null : str_repeat('•', max(0, strlen($a) - 4)) . substr($a, -4);
    }

    public function paymentLabel(): string
    {
        return match ($this->payment_method) {
            'bank'  => trim(($this->bank_name ?? 'Bank') . ' ' . ($this->maskedAccount() ?? '')),
            'mpesa' => 'M-Pesa ' . ($this->mpesa_phone ? '•••' . substr($this->mpesa_phone, -4) : ''),
            default => 'Cash',
        };
    }

    public function getAuditLabel(): string { return "Employee {$this->number} {$this->name}"; }
}
