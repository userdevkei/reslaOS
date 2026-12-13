<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class QuotationLine extends Model
{
    use HasStringId;

    public const STATUSES = [
        'pending'  => ['Pending', ''],
        'accepted' => ['Accepted', 'success'],
        'deferred' => ['Deferred', 'info'],
        'rejected' => ['Not taken', 'danger'],
        'expired'  => ['Expired', ''],
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4', 'reference_price' => 'decimal:4', 'unit_price' => 'decimal:4', 'discount_percent' => 'decimal:2',
            'net_price' => 'decimal:4', 'floor_price' => 'decimal:4', 'line_total' => 'decimal:2', 'tax_rate' => 'decimal:2',
            'available_at_quote' => 'decimal:4', 'below_floor' => 'boolean', 'decided_at' => 'datetime',
            'tax_amount' => 'decimal:2', 'gross_total' => 'decimal:2', 'valid_until' => 'date', 'accepted_quantity' => 'decimal:4',
        ];
    }

    public function quotation(): BelongsTo { return $this->belongsTo(Quotation::class); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function taxClass(): BelongsTo { return $this->belongsTo(TaxClass::class); }
    public function acceptance(): BelongsTo { return $this->belongsTo(QuotationAcceptance::class, 'acceptance_id'); }
    public function alternativeOf(): BelongsTo { return $this->belongsTo(self::class, 'alternative_of_id'); }
    public function orderLine(): HasOne { return $this->hasOne(SalesOrderLine::class); }

    public function isOpen(): bool
    {
        return in_array($this->status, ['pending', 'deferred'], true);
    }

    /** BR07: each line has its own validity; when not set it is the quotation's. */
    public function validUntil(): \Illuminate\Support\Carbon
    {
        return ($this->valid_until ?? $this->quotation->valid_until)->copy();
    }

    /** Expired once its last valid day has ended in the tenant time zone. */
    public function isExpired(): bool
    {
        try {
            $tz = (string) (setting('preferences')['timezone'] ?? 'Africa/Nairobi');
        } catch (\Throwable) {
            $tz = 'Africa/Nairobi';
        }

        return \Illuminate\Support\Carbon::parse($this->validUntil()->toDateString() . ' 23:59:59', $tz)->isPast();
    }

    /** Quantity that went on the order (the customer may take fewer than quoted). */
    public function orderedQuantity(): float
    {
        return $this->status === 'accepted' ? (float) ($this->accepted_quantity ?? $this->quantity) : 0.0;
    }

    public function discountValue(): float
    {
        return max(0, round(((float) $this->reference_price - (float) $this->net_price) * (float) $this->quantity, 2));
    }

    public function statusBadge(): string
    {
        [$label, $tone] = self::STATUSES[$this->status] ?? [$this->status, ''];

        return '<span class="badge' . ($tone ? ' badge-' . $tone : '') . '">' . e($label) . '</span>';
    }
}
