<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PriceFloor extends Model
{
    use Auditable, HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['floor_price' => 'decimal:4', 'min_margin_percent' => 'decimal:2', 'valid_from' => 'date', 'valid_to' => 'date'];
    }

    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function category(): BelongsTo { return $this->belongsTo(Category::class); }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }

    public function scopeLabel(): string
    {
        return $this->product ? $this->product->sku . ' — ' . $this->product->name : ($this->category ? 'Category: ' . $this->category->name : 'All products');
    }

    public function ruleLabel(): string
    {
        return collect([
            $this->floor_price !== null ? 'min KES ' . number_format((float) $this->floor_price, 2) : null,
            $this->min_margin_percent !== null ? 'cost + ' . rtrim(rtrim(number_format((float) $this->min_margin_percent, 2), '0'), '.') . '%' : null,
        ])->filter()->implode(' and ');
    }

    public function getAuditLabel(): string
    {
        return 'Price floor ' . $this->scopeLabel();
    }
}
