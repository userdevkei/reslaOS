<?php

namespace App\Models;

use App\Models\Concerns\BranchScoped;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PartnerRfq extends Model
{
    use Auditable, HasStringId, BranchScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'needed_by' => 'date', 'closes_at' => 'datetime', 'invited' => 'array'];
    }

    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function offers(): HasMany { return $this->hasMany(PartnerOffer::class, 'rfq_id'); }
    public function awardedOffer(): BelongsTo { return $this->belongsTo(PartnerOffer::class, 'awarded_offer_id'); }
    public function purchaseOrder(): BelongsTo { return $this->belongsTo(PurchaseOrder::class); }
    public function salesOrderLine(): BelongsTo { return $this->belongsTo(SalesOrderLine::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }

    public function getAuditLabel(): string { return "{$this->number} {$this->description}"; }
}
