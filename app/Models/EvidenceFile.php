<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** FND-05 evidence: an uploaded proof with its SHA-256 fingerprint. Never deleted, only voided. */
class EvidenceFile extends Model
{
    use HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['size' => 'integer', 'verified_at' => 'datetime', 'voided_at' => 'datetime'];
    }

    public function owner(): MorphTo { return $this->morphTo(); }
    public function uploader(): BelongsTo { return $this->belongsTo(User::class, 'uploaded_by'); }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    public function shortHash(): string
    {
        return substr($this->sha256, 0, 12);
    }

    public function integrityBadge(): string
    {
        return match ($this->integrity) {
            'ok'       => '<span class="badge badge-success" title="SHA-256 ' . e($this->sha256) . '">Verified</span>',
            'mismatch' => '<span class="badge badge-danger" title="The file no longer matches its fingerprint">Tampered</span>',
            'missing'  => '<span class="badge badge-danger">Missing</span>',
            default    => '<span class="badge" title="SHA-256 ' . e($this->sha256) . '">Not checked</span>',
        };
    }
}
