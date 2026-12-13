<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M038: "old part is replaced by new part from effective_from".
 * Only VERIFIED links that are in effect drive replacement suggestions (no obsolete or
 * unverified recommendations). Verification is maker-checker: the creator cannot verify.
 */
class ProductSupersession extends Model
{
    use Auditable, HasStringId;

    public const TYPES = [
        'replaced'        => 'Replaced by (one-way)',
        'interchangeable' => 'Fully interchangeable (two-way)',
    ];

    /** status => [label, tone] */
    public const STATUSES = [
        'pending'  => ['Pending verification', 'warning'],
        'verified' => ['Verified', 'success'],
        'rejected' => ['Rejected', 'danger'],
        'ended'    => ['Ended', ''],
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'quantity_ratio' => 'decimal:4',
            'effective_from' => 'date',
            'effective_to'   => 'date',
            'verified_at'    => 'datetime',
            'applied'        => 'boolean',
        ];
    }

    public function oldProduct(): BelongsTo { return $this->belongsTo(Product::class, 'old_product_id'); }
    public function newProduct(): BelongsTo { return $this->belongsTo(Product::class, 'new_product_id'); }
    public function creator(): BelongsTo    { return $this->belongsTo(User::class, 'created_by'); }
    public function verifier(): BelongsTo   { return $this->belongsTo(User::class, 'verified_by'); }

    /** Verified and in effect on $date (default today). */
    public function scopeInEffect(Builder $query, $date = null): Builder
    {
        $date = ($date ?? now())->toDateString();

        return $query->where('status', 'verified')
            ->whereDate('effective_from', '<=', $date)
            ->where(fn (Builder $q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date));
    }

    /** Links that still matter for cycle checks: anything not rejected/ended. */
    public function scopeLive(Builder $query): Builder
    {
        return $query->whereIn('status', ['pending', 'verified']);
    }

    public function isInEffect(): bool
    {
        $today = now()->startOfDay();

        return $this->status === 'verified'
            && $this->effective_from->lte($today)
            && ($this->effective_to === null || $this->effective_to->gte($today));
    }

    public function statusBadge(): string
    {
        [$label, $tone] = self::STATUSES[$this->status] ?? [$this->status, ''];
        if ($this->status === 'verified' && $this->effective_from->isFuture()) {
            [$label, $tone] = ['Verified · from ' . $this->effective_from->format('d M Y'), 'info'];
        }

        return '<span class="badge' . ($tone ? ' badge-' . $tone : '') . '">' . e($label) . '</span>';
    }

    /** Shows this record in the product's History tab. */
    public function getAuditMeta(): array
    {
        return ['product_id' => $this->old_product_id, 'related_product_id' => $this->new_product_id];
    }

    public function getAuditLabel(): string
    {
        return ($this->oldProduct?->sku ?? '?') . ' → ' . ($this->newProduct?->sku ?? '?');
    }
}
