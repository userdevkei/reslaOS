<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Company-wide weighted-average cost per product (maintained by the ledger). */
class ProductCost extends Model
{
    public $timestamps    = false;
    public $incrementing  = false;
    protected $primaryKey = 'product_id';
    protected $keyType    = 'string';
    protected $guarded    = [];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4', 'avg_cost' => 'decimal:4', 'value' => 'decimal:4', 'last_cost' => 'decimal:4',
            'last_received_at' => 'datetime', 'last_issued_at' => 'datetime', 'updated_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
}
