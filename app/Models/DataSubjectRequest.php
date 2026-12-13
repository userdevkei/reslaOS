<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DataSubjectRequest extends Model
{
    use Auditable, HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['received_at' => 'datetime', 'due_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    public function party(): BelongsTo { return $this->belongsTo(Party::class); }
    public function handler(): BelongsTo { return $this->belongsTo(User::class, 'handled_by'); }
    public function evidence(): BelongsTo { return $this->belongsTo(EvidenceFile::class, 'evidence_file_id'); }

    public function isOverdue(): bool { return in_array($this->status, ['open', 'in_progress'], true) && $this->due_at->isPast(); }

    public function getAuditLabel(): string { return "{$this->number} {$this->type} — {$this->requester_name}"; }
}
