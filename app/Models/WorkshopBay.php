<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class WorkshopBay extends Model
{
    use Auditable, HasStringId;

    public const KINDS = ['general' => 'General', 'electrical' => 'Electrical / diagnostics', 'body' => 'Body / paint', 'alignment' => 'Alignment / tyres', 'wash' => 'Wash', 'pdi' => 'PDI'];

    protected $guarded = ['id'];

    protected function casts(): array { return ['is_active' => 'boolean']; }

    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function currentJob(): HasOne { return $this->hasOne(ServiceJob::class, 'bay_id')->whereIn('status', ServiceJob::ON_FLOOR)->latest('started_at'); }
    public function getAuditLabel(): string { return "Bay {$this->code}"; }
}
