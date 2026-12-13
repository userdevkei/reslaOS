<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PartnerOffer extends Model
{
    use Auditable, HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['unit_price' => 'decimal:2', 'freight' => 'decimal:2', 'quantity_available' => 'decimal:4', 'valid_until' => 'date'];
    }

    public function rfq(): BelongsTo { return $this->belongsTo(PartnerRfq::class, 'rfq_id'); }
    public function partner(): BelongsTo { return $this->belongsTo(Partner::class); }

    public function landedCost(): float { return round((float) $this->unit_price + (float) $this->freight, 2); }

    public function getAuditLabel(): string { return 'Offer ' . ($this->partner?->code ?? '') . ' on ' . ($this->rfq?->number ?? ''); }

    public function getAuditMeta(): array { return ['rfq_id' => $this->rfq_id]; }
}
