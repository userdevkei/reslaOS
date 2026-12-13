<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** NF-04: a signed-off review of one user's access, with a snapshot of what was reviewed. */
class AccessReview extends Model
{
    use HasStringId;

    public const OUTCOMES = ['keep' => 'Access confirmed', 'reduce' => 'Reduce access', 'disable' => 'Disable the account'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'reviewed_at' => 'datetime'];
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }

    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }
}
