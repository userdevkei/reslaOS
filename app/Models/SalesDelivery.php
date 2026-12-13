<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesDelivery extends Model
{
    use Auditable, HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['delivery_date' => 'date', 'emailed_at' => 'datetime'];
    }

    public function order(): BelongsTo { return $this->belongsTo(SalesOrder::class, 'sales_order_id'); }
    public function lines(): HasMany { return $this->hasMany(SalesDeliveryLine::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }

    public function getAuditLabel(): string
    {
        return $this->number;
    }

    public function getAuditMeta(): array
    {
        return ['sales_order_id' => $this->sales_order_id];
    }
}
