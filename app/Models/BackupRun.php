<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BackupRun extends Model
{
    use Auditable, HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'finished_at' => 'datetime', 'verified_at' => 'datetime', 'purged_at' => 'datetime',
                'artifacts' => 'array', 'manifest' => 'array', 'size_bytes' => 'integer', 'duration_seconds' => 'integer'];
    }

    public function tests(): HasMany { return $this->hasMany(RestoreTest::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }

    public function isUsable(): bool { return $this->status === 'succeeded' && ! $this->purged_at && $this->integrity !== 'mismatch' && $this->integrity !== 'missing'; }

    public function statusBadge(): string
    {
        if ($this->purged_at) {
            return '<span class="badge">Purged</span>';
        }

        return match ($this->status) {
            'succeeded' => $this->integrity === 'ok' || $this->integrity === null ? '<span class="badge badge-success">OK</span>' : '<span class="badge badge-danger">Integrity ' . e($this->integrity) . '</span>',
            'failed'    => '<span class="badge badge-danger">Failed</span>',
            default     => '<span class="badge badge-info">Running</span>',
        };
    }

    public static function bytes(int|float|null $b): string
    {
        $b = (float) $b;
        foreach (['B', 'KB', 'MB', 'GB', 'TB'] as $u) {
            if ($b < 1024 || $u === 'TB') {
                return ($u === 'B' ? (int) $b : number_format($b, 1)) . ' ' . $u;
            }
            $b /= 1024;
        }

        return '';
    }

    public function getAuditLabel(): string { return "Backup {$this->number}"; }
}
