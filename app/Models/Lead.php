<?php

namespace App\Models;

use App\Models\Concerns\BranchScoped;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Lead extends Model
{
    use Auditable, HasStringId, BranchScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['estimated_value' => 'decimal:2', 'probability' => 'integer', 'score' => 'integer', 'next_action_at' => 'datetime', 'first_contact_at' => 'datetime', 'closed_at' => 'datetime', 'deferred_until' => 'date'];
    }

    public function party(): BelongsTo { return $this->belongsTo(Party::class); }
    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function owner(): BelongsTo { return $this->belongsTo(User::class, 'owner_id'); }
    public function agent(): BelongsTo { return $this->belongsTo(SalesAgent::class, 'agent_id'); }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function vehicleModel(): BelongsTo { return $this->belongsTo(VehicleModel::class); }
    public function activity(): BelongsTo { return $this->belongsTo(MarketingActivity::class, 'marketing_activity_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function activities(): HasMany { return $this->hasMany(LeadActivity::class)->latest('created_at'); }
    public function quotations(): HasMany { return $this->hasMany(Quotation::class); }
    public function deals(): HasMany { return $this->hasMany(VehicleDeal::class); }

    public function isOpen(): bool { return ! in_array($this->stage, ['won', 'lost'], true); }

    public function stageBadge(): string
    {
        [$label, $tone] = config("crm.leads.stages.{$this->stage}", [$this->stage, '']);

        return '<span class="badge' . ($tone ? ' badge-' . $tone : '') . '">' . e($label) . '</span>';
    }

    public function getAuditLabel(): string { return "{$this->number} {$this->name}"; }
}
