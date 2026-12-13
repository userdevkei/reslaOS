<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PriceListItem extends Model
{
    use Auditable, HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['price' => 'decimal:4', 'min_quantity' => 'decimal:4', 'valid_from' => 'date', 'valid_to' => 'date'];
    }

    public function priceList(): BelongsTo { return $this->belongsTo(PriceList::class); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }

    public function getAuditLabel(): string
    {
        return ($this->priceList?->code ?? 'List') . ' ' . ($this->product?->sku ?? '') . ' @ ' . number_format((float) $this->price, 2);
    }

    public function getAuditMeta(): array
    {
        return ['price_list_id' => $this->price_list_id, 'product_id' => $this->product_id];
    }
}
