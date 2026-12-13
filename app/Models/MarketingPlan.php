<?php

namespace App\Models;

use App\Models\Concerns\BranchScoped;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MarketingPlan extends Model
{
    use Auditable, HasStringId, BranchScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['week_start' => 'date', 'budget' => 'decimal:2'];
    }

    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function activities(): HasMany { return $this->hasMany(MarketingActivity::class, 'plan_id')->orderBy('scheduled_at'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }

    public function weekLabel(): string
    {
        return 'Week ' . $this->week_start->isoWeek() . ' · ' . $this->week_start->format('d M') . ' – ' . $this->week_start->copy()->addDays(6)->format('d M Y');
    }

    public function statusBadge(): string
    {
        $s = config("workflows.definitions.marketing_plan.states.{$this->status}", []);
        $t = $s['tone'] ?? '';

        return '<span class="badge' . ($t ? ' badge-' . $t : '') . '">' . e($s['label'] ?? $this->status) . '</span>';
    }

    public function getAuditLabel(): string { return 'Marketing plan ' . $this->weekLabel() . ($this->branch ? ' · ' . $this->branch->code : ''); }
}
