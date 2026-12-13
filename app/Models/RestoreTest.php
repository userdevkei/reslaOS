<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RestoreTest extends Model
{
    use Auditable, HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array { return ['started_at' => 'datetime', 'finished_at' => 'datetime', 'checks' => 'array', 'duration_seconds' => 'integer']; }

    public function backup(): BelongsTo { return $this->belongsTo(BackupRun::class, 'backup_run_id'); }
    public function performer(): BelongsTo { return $this->belongsTo(User::class, 'performed_by'); }
    public function evidence(): BelongsTo { return $this->belongsTo(EvidenceFile::class, 'evidence_file_id'); }

    public function statusBadge(): string
    {
        return match ($this->status) { 'passed' => '<span class="badge badge-success">Passed</span>', 'failed' => '<span class="badge badge-danger">Failed</span>', default => '<span class="badge badge-info">Running</span>' };
    }

    public function getAuditLabel(): string { return "Restore test {$this->number}"; }
}
