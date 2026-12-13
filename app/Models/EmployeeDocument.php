<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmployeeDocument extends Model
{
    use Auditable, HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array { return ['issued_on' => 'date', 'expires_on' => 'date', 'is_confidential' => 'boolean', 'reminded_at' => 'datetime']; }

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function file(): BelongsTo { return $this->belongsTo(EvidenceFile::class, 'evidence_file_id'); }

    public function expiryBadge(): string
    {
        if (! $this->expires_on) {
            return '<span class="muted small">No expiry</span>';
        }
        $days = (int) now()->startOfDay()->diffInDays($this->expires_on, false);

        return match (true) {
            $days < 0   => '<span class="badge badge-danger">Expired ' . e($this->expires_on->format('d M Y')) . '</span>',
            $days <= (int) config('hr.document_reminder_days', 30) => '<span class="badge badge-warning">Expires ' . e($this->expires_on->format('d M Y')) . '</span>',
            default     => '<span class="small">' . e($this->expires_on->format('d M Y')) . '</span>',
        };
    }
}
