<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

class IntegrationLog extends Model
{
    use HasStringId, MassPrunable;

    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'http_status' => 'integer', 'duration_ms' => 'integer'];
    }

    /** php artisan model:prune */
    public function prunable()
    {
        return static::where('created_at', '<', now()->subDays((int) config('integrations.log_retention_days', 90)));
    }
}
