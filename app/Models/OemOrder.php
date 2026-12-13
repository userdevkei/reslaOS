<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OemOrder extends Model
{
    use Auditable, HasStringId, \App\Models\Concerns\GuardsStatus;   // BR14

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'acknowledged_at' => 'datetime', 'eta' => 'date'];
    }

    public const STATUSES = ['preparing' => ['Preparing', ''], 'submitted' => ['Submitted to distributor', 'info'], 'acknowledged' => ['Acknowledged', 'info'],
                             'partially_shipped' => ['Part shipped', 'warning'], 'shipped' => ['Shipped', 'success'], 'closed' => ['Closed', ''], 'cancelled' => ['Cancelled', 'danger']];

    public function purchaseOrder(): BelongsTo { return $this->belongsTo(PurchaseOrder::class); }
    public function lines(): HasMany { return $this->hasMany(OemOrderLine::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }

    public function statusBadge(): string
    {
        [$l, $t] = self::STATUSES[$this->status] ?? [$this->status, ''];

        return '<span class="badge' . ($t ? ' badge-' . $t : '') . '">' . e($l) . '</span>';
    }

    public function getAuditLabel(): string { return 'OEM order ' . ($this->purchaseOrder?->number ?? $this->id); }
}
