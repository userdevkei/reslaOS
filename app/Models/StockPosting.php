<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One posted operation (append-only). The idempotency_key makes re-posting a no-op. */
class StockPosting extends Model
{
    use HasStringId;

    public $timestamps   = false;
    public $incrementing = false;
    protected $keyType   = 'string';
    protected $guarded   = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function moves(): HasMany { return $this->hasMany(StockMove::class, 'posting_id')->orderBy('seq'); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
