<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A hold on available stock. Reserving moves quantity available → reserved through the ledger. */
class StockReservation extends Model
{
    use Auditable, HasStringId;

    public const STATUSES = [
        'active'    => ['Active', 'info'],
        'fulfilled' => ['Issued', 'success'],
        'released'  => ['Released', ''],
        'expired'   => ['Expired', 'warning'],
    ];

    public const SOURCES = [
        'manual'    => 'Manual hold',
        'quotation' => 'Quotation',
        'order'     => 'Sales order',
        'job_card'  => 'Workshop job card',
        'api'       => 'API / channel',
    ];

    protected $guarded = ['id'];

    protected array $auditExclude = ['allocations'];

    protected function casts(): array
    {
        return [
            'allocations'       => 'array',
            'quantity'          => 'decimal:4',
            'quantity_issued'   => 'decimal:4',
            'quantity_released' => 'decimal:4',
            'expires_at'        => 'datetime',
            'closed_at'         => 'datetime',
        ];
    }

    public function product(): BelongsTo   { return $this->belongsTo(Product::class); }
    public function warehouse(): BelongsTo { return $this->belongsTo(Warehouse::class); }
    public function creator(): BelongsTo   { return $this->belongsTo(User::class, 'created_by'); }

    public function open(): float
    {
        return max(0, round((float) $this->quantity - (float) $this->quantity_issued - (float) $this->quantity_released, 4));
    }

    public function statusBadge(): string
    {
        [$label, $tone] = self::STATUSES[$this->status] ?? [$this->status, ''];

        return '<span class="badge' . ($tone ? ' badge-' . $tone : '') . '">' . e($label) . '</span>';
    }

    public function getAuditMeta(): array
    {
        return ['product_id' => $this->product_id];
    }

    public function getAuditLabel(): string
    {
        return $this->number;
    }
}
