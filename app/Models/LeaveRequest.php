<?php

namespace App\Models;

use App\Models\Concerns\BranchScoped;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LeaveRequest extends Model
{
    use Auditable, HasStringId, BranchScoped;

    protected $guarded = ['id'];

    protected function casts(): array { return ['start_date' => 'date', 'end_date' => 'date', 'half_day' => 'boolean', 'days' => 'decimal:2']; }

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function type(): BelongsTo { return $this->belongsTo(LeaveType::class, 'leave_type_id'); }
    public function reliever(): BelongsTo { return $this->belongsTo(Employee::class, 'reliever_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function evidence(): BelongsTo { return $this->belongsTo(EvidenceFile::class, 'evidence_file_id'); }

    public function statusBadge(): string
    {
        [$l, $t] = match ($this->status) { 'pending' => ['Pending', 'warning'], 'approved' => ['Approved', 'success'], 'rejected' => ['Declined', 'danger'],
            'cancelled' => ['Cancelled', ''], default => ['Draft', ''] };

        return '<span class="badge' . ($t ? ' badge-' . $t : '') . '">' . e($l) . '</span>';
    }

    public function getAuditLabel(): string { return "Leave {$this->number}"; }
}
