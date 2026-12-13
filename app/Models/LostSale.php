<?php

namespace App\Models;

use App\Models\Concerns\BranchScoped;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LostSale extends Model
{
    use Auditable, HasStringId, BranchScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'notified_at' => 'datetime', 'quantity' => 'decimal:4', 'competitor_price' => 'decimal:2', 'our_price' => 'decimal:2', 'estimated_value' => 'decimal:2', 'follow_up' => 'boolean'];
    }

    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function vehicleModel(): BelongsTo { return $this->belongsTo(VehicleModel::class); }
    public function capturer(): BelongsTo { return $this->belongsTo(User::class, 'captured_by'); }
    public function order(): BelongsTo { return $this->belongsTo(SalesOrder::class, 'sales_order_id'); }

    public function reasonLabel(): string { return config("crm.lost_sales.reasons.{$this->reason}", $this->reason); }

    public function itemLabel(): string
    {
        if ($this->product) {
            return "{$this->product->sku} — {$this->product->name}";
        }

        return trim(($this->part_number ?? '') . ' ' . ($this->description ?? '')) ?: '—';
    }

    public function getAuditLabel(): string { return 'Lost sale ' . $this->itemLabel(); }
}
