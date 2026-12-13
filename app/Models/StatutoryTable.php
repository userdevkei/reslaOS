<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StatutoryTable extends Model
{
    use Auditable, HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array { return ['effective_from' => 'date', 'data' => 'array']; }

    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function getAuditLabel(): string { return strtoupper($this->code) . ' table from ' . $this->effective_from?->toDateString(); }
}
