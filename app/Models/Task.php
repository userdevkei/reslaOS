<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Task extends Model
{
    use Auditable, HasStringId;

    public const TYPES = [
        'approval'         => 'Approval',
        'receive_transfer' => 'Receive transfer',
        'document_expiry'  => 'Document expiry',
        'incident'         => 'Incident',
        'follow_up'        => 'Follow-up',
        'manual'           => 'Task',
    ];

    public const PRIORITIES = ['low' => 'Low', 'normal' => 'Normal', 'high' => 'High', 'urgent' => 'Urgent'];

    public const STATUSES = [
        'open'        => ['Open', 'info'],
        'in_progress' => ['In progress', 'warning'],
        'done'        => ['Done', 'success'],
        'cancelled'   => ['Cancelled', ''],
    ];

    protected $guarded = ['id'];

    protected array $auditExclude = ['last_escalated_at'];

    protected function casts(): array
    {
        return [
            'due_at' => 'datetime', 'breached_at' => 'datetime', 'last_escalated_at' => 'datetime',
            'completed_at' => 'datetime', 'escalation_level' => 'integer',
        ];
    }

    public function assignee(): BelongsTo  { return $this->belongsTo(User::class, 'assignee_id'); }
    public function creator(): BelongsTo   { return $this->belongsTo(User::class, 'created_by'); }
    public function completer(): BelongsTo { return $this->belongsTo(User::class, 'completed_by'); }
    public function branch(): BelongsTo    { return $this->belongsTo(Branch::class); }

    public function scopeOpen(Builder $q): Builder
    {
        return $q->whereIn('status', ['open', 'in_progress']);
    }

    /** Tasks this user should see: assigned to them, or in a queue of a permission they hold (and their branches). */
    public function scopeVisibleTo(Builder $q, User $user, array $permissions, ?array $branchIds = null): Builder
    {
        return $q->where(function (Builder $w) use ($user, $permissions, $branchIds) {
            $w->where('assignee_id', $user->id)
              ->orWhere(function (Builder $queue) use ($permissions, $branchIds) {
                  $queue->whereNull('assignee_id')->whereIn('assignee_permission', $permissions ?: ['__none__'])
                        ->when($branchIds !== null, fn ($b) => $b->where(fn ($x) => $x->whereNull('branch_id')->orWhereIn('branch_id', $branchIds)));
              });
        });
    }

    public function isOverdue(): bool
    {
        return in_array($this->status, ['open', 'in_progress'], true) && $this->due_at && $this->due_at->isPast();
    }

    public function statusBadge(): string
    {
        [$label, $tone] = self::STATUSES[$this->status] ?? [$this->status, ''];
        if ($this->isOverdue()) {
            [$label, $tone] = ['Overdue' . ($this->escalation_level ? ' · esc. ' . $this->escalation_level : ''), 'danger'];
        }

        return '<span class="badge' . ($tone ? ' badge-' . $tone : '') . '">' . e($label) . '</span>';
    }

    public function getAuditLabel(): string
    {
        return $this->number . ' — ' . $this->title;
    }
}
