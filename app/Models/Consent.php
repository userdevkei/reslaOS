<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Consent extends Model
{
    use HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['captured_at' => 'datetime'];
    }

    public function party(): BelongsTo { return $this->belongsTo(Party::class); }
    public function capturer(): BelongsTo { return $this->belongsTo(User::class, 'captured_by'); }
    public function evidence(): BelongsTo { return $this->belongsTo(EvidenceFile::class, 'evidence_file_id'); }

    public $timestamps = false;

    /** Append-only: the ledger is evidence under the Data Protection Act. */
    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Consent records are append-only — record a new entry instead.'));
        static::deleting(fn () => throw new \LogicException('Consent records are append-only.'));
    }
}
