<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseOrderLine extends Model
{
    use Auditable, HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'quantity'          => 'decimal:4',
            'quantity_received' => 'decimal:4',
            'unit_price'        => 'decimal:4',
            'discount_percent'  => 'decimal:2',
            'tax_rate'          => 'decimal:2',
            'line_total'        => 'decimal:2',
        ];
    }

    public function order(): BelongsTo    { return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id'); }
    public function product(): BelongsTo  { return $this->belongsTo(Product::class); }
    public function taxClass(): BelongsTo { return $this->belongsTo(TaxClass::class); }

    public function outstanding(): float
    {
        return max(0, round((float) $this->quantity - (float) $this->quantity_received, 4));
    }

    /** Net unit price after discount, in PO currency. */
    public function netUnitPrice(): float
    {
        return round((float) $this->unit_price * (1 - (float) $this->discount_percent / 100), 4);
    }

    public function getAuditMeta(): array
    {
        return ['purchase_order_id' => $this->purchase_order_id, 'product_id' => $this->product_id];
    }

    public function getAuditLabel(): string
    {
        return 'Line ' . $this->line_no;
    }
}
