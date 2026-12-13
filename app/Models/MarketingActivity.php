<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MarketingActivity extends Model
{
    use Auditable, HasStringId, \App\Models\Concerns\GuardsStatus;   // BR14

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['audience' => 'array', 'scheduled_at' => 'datetime', 'budget' => 'decimal:2', 'actual_cost' => 'decimal:2'];
    }

    public const STATUSES = ['planned' => ['Planned', ''], 'sending' => ['Sending', 'warning'], 'done' => ['Done', 'success'], 'cancelled' => ['Cancelled', '']];

    public function plan(): BelongsTo { return $this->belongsTo(MarketingPlan::class, 'plan_id'); }
    public function owner(): BelongsTo { return $this->belongsTo(User::class, 'owner_id'); }
    public function recipients(): HasMany { return $this->hasMany(CampaignRecipient::class, 'activity_id'); }
    public function leads(): HasMany { return $this->hasMany(Lead::class, 'marketing_activity_id'); }

    public function isSendable(): bool { return in_array($this->channel, config('crm.marketing.sendable', []), true); }

    public function statusBadge(): string
    {
        [$l, $t] = self::STATUSES[$this->status] ?? [$this->status, ''];

        return '<span class="badge' . ($t ? ' badge-' . $t : '') . '">' . e($l) . '</span>';
    }

    public function getAuditLabel(): string { return "Activity {$this->code} {$this->title}"; }

    public function getAuditMeta(): array { return ['plan_id' => $this->plan_id]; }
}
