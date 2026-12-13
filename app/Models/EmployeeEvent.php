<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmployeeEvent extends Model
{
    use Auditable, HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array { return ['effective_date' => 'date', 'changes' => 'array', 'amount' => 'decimal:2', 'applied_at' => 'datetime']; }

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function evidence(): BelongsTo { return $this->belongsTo(EvidenceFile::class, 'evidence_file_id'); }

    public function typeLabel(): string { return config("hr.events.{$this->type}.label", ucfirst(str_replace('_', ' ', $this->type))); }

    public function statusBadge(): string
    {
        [$l, $t] = match ($this->status) { 'pending' => ['Pending approval', 'warning'], 'approved' => [$this->applied_at ? 'Applied' : 'Approved — effective ' . $this->effective_date?->format('d M Y'), $this->applied_at ? 'success' : 'info'], 'rejected' => ['Returned', 'danger'],
            'cancelled' => ['Cancelled', ''], default => ['Draft', ''] };

        return '<span class="badge' . ($t ? ' badge-' . $t : '') . '">' . e($l) . '</span>';
    }

    public function getAuditLabel(): string { return "HR event {$this->number}"; }
}
