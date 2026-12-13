<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierReview extends Model
{
    use Auditable, HasStringId;

    public const CRITERIA = ['quality' => 'Quality', 'delivery' => 'Delivery', 'price' => 'Price', 'service' => 'Service'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['period_end' => 'date', 'quality' => 'integer', 'delivery' => 'integer', 'price' => 'integer', 'service' => 'integer'];
    }

    public function supplier(): BelongsTo { return $this->belongsTo(Supplier::class); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }

    public function average(): float
    {
        return round(($this->quality + $this->delivery + $this->price + $this->service) / 4, 2);
    }

    public function getAuditLabel(): string
    {
        return 'Review ' . $this->period_end?->format('M Y') . ($this->supplier ? ' — ' . $this->supplier->name : '');
    }

    public function getAuditMeta(): array
    {
        return ['supplier_id' => $this->supplier_id];
    }
}
