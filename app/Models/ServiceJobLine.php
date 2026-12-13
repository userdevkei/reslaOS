<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceJobLine extends Model
{
    use HasStringId;

    public const TYPES = ['labour' => 'Labour', 'part' => 'Part', 'sublet' => 'Sublet', 'fee' => 'Fee / consumables'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'unit_price' => 'decimal:4', 'net_price' => 'decimal:4', 'discount_percent' => 'decimal:3', 'tax_rate' => 'decimal:3',
            'line_total' => 'decimal:2', 'quantity_issued' => 'decimal:4', 'is_variation' => 'boolean'];
    }

    public function job(): BelongsTo { return $this->belongsTo(ServiceJob::class, 'service_job_id'); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function technician(): BelongsTo { return $this->belongsTo(User::class, 'technician_id'); }

    public function isPart(): bool { return $this->type === 'part' && $this->product_id; }
    public function totalWithTax(): float { return round((float) $this->line_total * (1 + (float) $this->tax_rate / 100), 2); }

    /** Held for this line in stores (active reservations). */
    public function reservedQty(): float
    {
        return (float) StockReservation::where('source_type', 'job')->where('source_reference', $this->id)->where('status', 'active')
            ->get()->sum(fn ($r) => $r->open());
    }
}
