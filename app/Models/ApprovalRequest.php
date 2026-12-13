<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ApprovalRequest extends Model
{
    use Auditable, HasStringId;

    public const STATUSES = [
        'pending'   => ['Pending', 'warning'],
        'approved'  => ['Approved', 'success'],
        'rejected'  => ['Rejected', 'danger'],
        'cancelled' => ['Cancelled', ''],
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['steps' => 'array', 'amount' => 'decimal:2', 'decided_at' => 'datetime', 'current_level' => 'integer'];
    }

    public function subject(): MorphTo     { return $this->morphTo(); }
    public function requester(): BelongsTo { return $this->belongsTo(User::class, 'requested_by'); }
    public function decider(): BelongsTo   { return $this->belongsTo(User::class, 'decided_by'); }

    public function currentStep(): ?array
    {
        foreach ($this->steps ?? [] as $step) {
            if (($step['level'] ?? 0) === $this->current_level) {
                return $step;
            }
        }

        return null;
    }

    public function statusBadge(): string
    {
        [$label, $tone] = self::STATUSES[$this->status] ?? [$this->status, ''];
        $levels = count($this->steps ?? []);
        if ($this->status === 'pending' && $levels > 1) {
            $label .= " · level {$this->current_level} of {$levels}";
        }

        return '<span class="badge' . ($tone ? ' badge-' . $tone : '') . '">' . e($label) . '</span>';
    }

    public function getAuditLabel(): string
    {
        return $this->number . ($this->subject_label ? ' — ' . $this->subject_label : '');
    }
}
