<?php

namespace App\Models;

use App\Models\Concerns\BranchScoped;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class GatePass extends Model
{
    use Auditable, HasStringId, BranchScoped;

    protected $guarded = ['id'];

    protected function casts(): array { return ['valid_until' => 'datetime', 'used_at' => 'datetime']; }

    public function subject(): MorphTo { return $this->morphTo(); }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function issuer(): BelongsTo { return $this->belongsTo(User::class, 'issued_by'); }

    public function isUsable(): bool { return $this->status === 'issued' && $this->valid_until->isFuture(); }

    public function statusBadge(): string
    {
        [$l, $t] = match (true) {
            $this->status === 'used' => ['Used ' . $this->used_at?->format('d M H:i'), 'success'],
            $this->status === 'void' => ['Void', 'danger'],
            $this->valid_until->isPast() => ['Expired', 'warning'],
            default => ['Valid', 'info'],
        };

        return '<span class="badge badge-' . $t . '">' . e($l) . '</span>';
    }

    public function getAuditLabel(): string { return "Gate pass {$this->number}"; }
}
