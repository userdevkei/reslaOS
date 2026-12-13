<?php

namespace App\Models;

use App\Models\Concerns\BranchScoped;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class VehicleDeal extends Model
{
    use Auditable, HasStringId, BranchScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['budget' => 'decimal:2', 'quoted_price' => 'decimal:2', 'final_price' => 'decimal:2', 'expected_handover' => 'date', 'handed_over_at' => 'datetime', 'quantity' => 'integer'];
    }

    public function lead(): BelongsTo { return $this->belongsTo(Lead::class); }
    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function agent(): BelongsTo { return $this->belongsTo(SalesAgent::class, 'agent_id'); }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function vehicleModel(): BelongsTo { return $this->belongsTo(VehicleModel::class); }
    public function events(): HasMany { return $this->hasMany(VehicleDealEvent::class)->latest('created_at'); }
    public function commission(): HasOne { return $this->hasOne(AgentCommission::class); }
    public function invoice(): BelongsTo { return $this->belongsTo(Invoice::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }

    public function stageBadge(): string
    {
        [$l, $t] = config("crm.vehicles.stages.{$this->stage}", [$this->stage, '']);

        return '<span class="badge' . ($t ? ' badge-' . $t : '') . '">' . e($l) . '</span>';
    }

    public function modelLabel(): string
    {
        $m = $this->vehicleModel;

        return $m ? trim(($m->make?->name ?? '') . ' ' . $m->name) : 'Model not set';
    }

    public function getAuditLabel(): string { return "{$this->number} " . $this->modelLabel(); }
}
