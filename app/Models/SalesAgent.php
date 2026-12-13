<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesAgent extends Model
{
    use Auditable, HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['commission_value' => 'decimal:4', 'is_active' => 'boolean'];
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function party(): BelongsTo { return $this->belongsTo(Party::class); }
    public function deals(): HasMany { return $this->hasMany(VehicleDeal::class, 'agent_id'); }
    public function commissions(): HasMany { return $this->hasMany(AgentCommission::class, 'agent_id'); }

    public function commissionLabel(): string
    {
        return $this->commission_type === 'percent' ? rtrim(rtrim(number_format((float) $this->commission_value, 2), '0'), '.') . '% of price' : 'KES ' . number_format((float) $this->commission_value, 0) . ' per vehicle';
    }

    public function getAuditLabel(): string { return "Agent {$this->code} {$this->name}"; }
}
