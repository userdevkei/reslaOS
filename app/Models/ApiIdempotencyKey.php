<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

class ApiIdempotencyKey extends Model
{
    use HasStringId, MassPrunable;

    protected $guarded = [];

    public function prunable()
    {
        return static::where('created_at', '<', now()->subHours((int) config('integrations.idempotency_retention_hours', 24)));
    }
}
