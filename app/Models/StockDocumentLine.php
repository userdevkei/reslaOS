<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockDocumentLine extends Model
{
    use Auditable, HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'quantity'          => 'decimal:4',
            'unit_cost'         => 'decimal:4',
            'system_quantity'   => 'decimal:4',
            'counted_quantity'  => 'decimal:4',
            'received_quantity' => 'decimal:4',
        ];
    }

    public function document(): BelongsTo { return $this->belongsTo(StockDocument::class, 'stock_document_id'); }
    public function product(): BelongsTo  { return $this->belongsTo(Product::class); }
    public function bin(): BelongsTo      { return $this->belongsTo(Bin::class); }
    public function toBin(): BelongsTo    { return $this->belongsTo(Bin::class, 'to_bin_id'); }
    public function poLine(): BelongsTo   { return $this->belongsTo(PurchaseOrderLine::class, 'purchase_order_line_id'); }

    public function variance(): ?float
    {
        return $this->counted_quantity === null ? null : round((float) $this->counted_quantity - (float) $this->system_quantity, 4);
    }

    public function getAuditMeta(): array
    {
        return ['stock_document_id' => $this->stock_document_id, 'product_id' => $this->product_id];
    }

    public function getAuditLabel(): string
    {
        return 'Line ' . $this->line_no;
    }
}
