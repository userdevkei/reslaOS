<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BackupIncident extends Model
{
    use Auditable, HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array { return ['resolved_at' => 'datetime']; }

    public function backup(): BelongsTo { return $this->belongsTo(BackupRun::class, 'backup_run_id'); }
    public function resolver(): BelongsTo { return $this->belongsTo(User::class, 'resolved_by'); }

    public function severityBadge(): string
    {
        return '<span class="badge badge-' . match ($this->severity) { 'critical' => 'danger', 'high' => 'warning', default => 'info' } . '">' . e(ucfirst($this->severity)) . '</span>';
    }

    public function getAuditLabel(): string { return "Backup incident {$this->number}"; }
}
