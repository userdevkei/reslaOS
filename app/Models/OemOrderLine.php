<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OemOrderLine extends Model
{
    use HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['confirmed_qty' => 'decimal:4', 'backorder_qty' => 'decimal:4', 'shipped_qty' => 'decimal:4', 'cancelled_qty' => 'decimal:4', 'eta' => 'date', 'updated_from_oem_at' => 'datetime'];
    }

    public function order(): BelongsTo { return $this->belongsTo(OemOrder::class, 'oem_order_id'); }
    public function poLine(): BelongsTo { return $this->belongsTo(PurchaseOrderLine::class, 'purchase_order_line_id'); }
    public function salesOrderLine(): BelongsTo { return $this->belongsTo(SalesOrderLine::class); }

    public function statusBadge(): string
    {
        [$l, $t] = config("crm.oem.line_statuses.{$this->oem_status}", [$this->oem_status, '']);

        return '<span class="badge' . ($t ? ' badge-' . $t : '') . '">' . e($l) . '</span>';
    }
}
