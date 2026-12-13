<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LeaveLedger extends Model
{
    use HasStringId;

    protected $table = 'leave_ledger';
    protected $guarded = ['id'];
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        // Append-only: a correction is a new entry, never an edit.
        static::updating(fn () => throw new \LogicException('Leave ledger entries cannot be changed; post an adjustment.'));
    }

    protected function casts(): array { return ['days' => 'decimal:2', 'entry_date' => 'date', 'year' => 'integer']; }

    public function type(): BelongsTo { return $this->belongsTo(LeaveType::class, 'leave_type_id'); }
    public function request(): BelongsTo { return $this->belongsTo(LeaveRequest::class, 'leave_request_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
}
