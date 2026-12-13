<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentCommission extends Model
{
    use Auditable, HasStringId, \App\Models\Concerns\GuardsStatus;   // BR14

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['base_amount' => 'decimal:2', 'amount' => 'decimal:2', 'approved_at' => 'datetime', 'paid_at' => 'datetime'];
    }

    public const STATUSES = ['pending' => ['Pending approval', 'warning'], 'approved' => ['Approved', 'info'], 'paid' => ['Paid', 'success'], 'cancelled' => ['Cancelled', '']];

    public function agent(): BelongsTo { return $this->belongsTo(SalesAgent::class, 'agent_id'); }
    public function deal(): BelongsTo { return $this->belongsTo(VehicleDeal::class, 'vehicle_deal_id'); }
    public function approver(): BelongsTo { return $this->belongsTo(User::class, 'approved_by'); }

    public function statusBadge(): string
    {
        [$l, $t] = self::STATUSES[$this->status] ?? [$this->status, ''];

        return '<span class="badge' . ($t ? ' badge-' . $t : '') . '">' . e($l) . '</span>';
    }

    public function getAuditLabel(): string { return 'Commission ' . ($this->deal?->number ?? '') . ' — ' . ($this->agent?->name ?? ''); }
    public function payslip(): \Illuminate\Database\Eloquent\Relations\BelongsTo { return $this->belongsTo(Payslip::class); }
}
