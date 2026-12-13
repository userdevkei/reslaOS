<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\GuardsStatus;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** FR-12: stock moved from available to quarantine with an owner, a reason and a review date; released by a second person. */
class StockHold extends Model
{
    use Auditable, GuardsStatus, HasStringId;

    public const STATUSES = [
        'held'              => ['On hold', 'warning'],
        'release_requested' => ['Release requested', 'info'],
        'released'          => ['Released', 'success'],
        'written_off'       => ['Written off', 'danger'],
    ];

    public const REASONS = [
        'suspected_damage'      => 'Suspected damage',
        'quality_check'         => 'Quality / inspection',
        'supplier_claim'        => 'Supplier claim / return pending',
        'counterfeit_suspicion' => 'Suspected counterfeit',
        'recall'                => 'Recall / technical bulletin',
        'count_variance'        => 'Count variance under investigation',
        'customer_dispute'      => 'Customer dispute / warranty',
        'other'                 => 'Other',
    ];

    public const RELEASE_TO = ['available' => 'Back to available stock', 'damaged' => 'Move to damaged stock', 'write_off' => 'Write off (scrap / return)'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'review_by' => 'date', 'placed_at' => 'datetime', 'release_requested_at' => 'datetime', 'released_at' => 'datetime'];
    }

    public function product(): BelongsTo   { return $this->belongsTo(Product::class); }
    public function warehouse(): BelongsTo { return $this->belongsTo(Warehouse::class); }
    public function bin(): BelongsTo       { return $this->belongsTo(Bin::class); }
    public function owner(): BelongsTo     { return $this->belongsTo(User::class, 'owner_id'); }
    public function placer(): BelongsTo    { return $this->belongsTo(User::class, 'placed_by'); }
    public function requester(): BelongsTo { return $this->belongsTo(User::class, 'release_requested_by'); }
    public function releaser(): BelongsTo  { return $this->belongsTo(User::class, 'released_by'); }

    public function isOpen(): bool { return in_array($this->status, ['held', 'release_requested'], true); }

    public function isOverdue(): bool { return $this->isOpen() && $this->review_by->lt(today()); }

    public function statusBadge(): string
    {
        [$l, $t] = self::STATUSES[$this->status] ?? [$this->status, ''];

        return '<span class="badge' . ($t ? " badge-{$t}" : '') . '">' . e($l) . '</span>';
    }

    public function getAuditLabel(): string { return (string) $this->number; }

    public function getAuditMeta(): array { return ['product_id' => $this->product_id]; }
}
