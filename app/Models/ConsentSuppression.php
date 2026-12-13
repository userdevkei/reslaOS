<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConsentSuppression extends Model
{
    use Auditable, HasStringId;

    protected $guarded = ['id'];

    public function party(): BelongsTo { return $this->belongsTo(Party::class); }

    public function getAuditLabel(): string { return "Suppressed {$this->channel} {$this->handle}"; }
}
