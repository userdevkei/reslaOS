<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use App\Services\Stock\Qty;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesOrderLine extends Model
{
    use HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4', 'unit_price' => 'decimal:4', 'discount_percent' => 'decimal:2', 'net_price' => 'decimal:4',
            'tax_rate' => 'decimal:2', 'line_total' => 'decimal:2', 'reference_price' => 'decimal:4', 'below_floor' => 'boolean',
            'quantity_reserved' => 'decimal:4', 'quantity_delivered' => 'decimal:4', 'quantity_cancelled' => 'decimal:4',
        ];
    }

    public function order(): BelongsTo { return $this->belongsTo(SalesOrder::class, 'sales_order_id'); }
    public function quotationLine(): BelongsTo { return $this->belongsTo(QuotationLine::class); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function taxClass(): BelongsTo { return $this->belongsTo(TaxClass::class); }

    public function reservations()
    {
        return StockReservation::where('source_type', 'order')->where('source_reference', $this->id);
    }

    /** Still to deliver (ordered − delivered − cancelled). */
    public function outstanding(): float
    {
        return max(0, round((float) $this->quantity - (float) $this->quantity_delivered - (float) $this->quantity_cancelled, 4));
    }

    /** Outstanding and not held: needs stock (backorder). */
    public function backordered(): float
    {
        return max(0, round($this->outstanding() - (float) $this->quantity_reserved, 4));
    }

    public function showQty(string $field): string
    {
        return Qty::show($this->{$field});
    }
}
