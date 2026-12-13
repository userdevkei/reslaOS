<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M004 derived quantity per slot (product × warehouse × bin × lot × state). Rebuildable from stock_moves. */
class StockBalance extends Model
{
    use HasStringId;

    public $timestamps   = false;
    public $incrementing = false;
    protected $keyType   = 'string';
    protected $guarded   = [];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'updated_at' => 'datetime'];
    }

    public function product(): BelongsTo   { return $this->belongsTo(Product::class); }
    public function warehouse(): BelongsTo { return $this->belongsTo(Warehouse::class); }
    public function bin(): BelongsTo       { return $this->belongsTo(Bin::class); }
}
