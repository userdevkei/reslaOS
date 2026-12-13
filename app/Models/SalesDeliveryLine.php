<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesDeliveryLine extends Model
{
    use HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4'];
    }

    public function delivery(): BelongsTo { return $this->belongsTo(SalesDelivery::class, 'sales_delivery_id'); }
    public function orderLine(): BelongsTo { return $this->belongsTo(SalesOrderLine::class, 'sales_order_line_id'); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
}
