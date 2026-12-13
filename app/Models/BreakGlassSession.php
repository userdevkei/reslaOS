<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** X-05 emergency elevated access: time-limited, reasoned, flagged on every action, reviewed within one working day. */
class BreakGlassSession extends Model
{
    use HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'expires_at' => 'datetime', 'ended_at' => 'datetime', 'reviewed_at' => 'datetime',
                'review_due_at' => 'datetime', 'review_escalated_at' => 'datetime'];
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }

    public function isActive(): bool { return ! $this->ended_at && $this->expires_at->isFuture(); }

    public function isReviewOverdue(): bool
    {
        return ! $this->reviewed_at && $this->review_due_at && $this->review_due_at->isPast();
    }
}
