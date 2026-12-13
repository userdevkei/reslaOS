<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerPrice extends Model
{
    use Auditable, HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['price' => 'decimal:4', 'valid_from' => 'date', 'valid_to' => 'date'];
    }

    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }

    public function getAuditLabel(): string
    {
        return 'Customer price ' . ($this->product?->sku ?? '') . ' — ' . ($this->customer?->name ?? '');
    }

    public function getAuditMeta(): array
    {
        return ['customer_id' => $this->customer_id, 'product_id' => $this->product_id];
    }
}
