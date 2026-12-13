<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class WorkflowInstance extends Model
{
    use HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['context' => 'array', 'entered_at' => 'datetime'];
    }

    public function subject(): MorphTo  { return $this->morphTo(); }
    public function history(): HasMany  { return $this->hasMany(WorkflowHistory::class, 'instance_id')->orderBy('created_at'); }
}
