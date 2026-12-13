<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** LPO (local purchase order). Stock does NOT change here — only when goods are received (GRN). */
class PurchaseOrder extends Model
{
    use Auditable, HasStringId, \App\Models\Concerns\GuardsStatus;   // BR14

    /** status => [label, tone] */
    public const STATUSES = [
        'draft'              => ['Draft', ''],
        'submitted'          => ['Awaiting approval', 'warning'],
        'approved'           => ['Approved', 'info'],
        'partially_received' => ['Partly received', 'info'],
        'received'           => ['Received', 'success'],
        'closed'             => ['Closed', ''],
        'cancelled'          => ['Cancelled', 'danger'],
    ];

    /** Statuses in which goods can still be received. */
    public const RECEIVABLE = ['approved', 'partially_received'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'order_date'    => 'date',
            'expected_date' => 'date',
            'exchange_rate' => 'decimal:6',
            'subtotal'      => 'decimal:2',
            'tax_total'     => 'decimal:2',
            'total'         => 'decimal:2',
            'total_base'    => 'decimal:2',
            'submitted_at'  => 'datetime',
            'approved_at'   => 'datetime',
            'cancelled_at'  => 'datetime',
        ];
    }

    public function supplier(): BelongsTo  { return $this->belongsTo(Supplier::class); }
    public function warehouse(): BelongsTo { return $this->belongsTo(Warehouse::class); }
    public function lines(): HasMany       { return $this->hasMany(PurchaseOrderLine::class)->orderBy('line_no'); }
    public function receipts(): HasMany    { return $this->hasMany(StockDocument::class)->where('type', 'receipt'); }
    public function creator(): BelongsTo   { return $this->belongsTo(User::class, 'created_by'); }
    public function submitter(): BelongsTo { return $this->belongsTo(User::class, 'submitted_by'); }
    public function approver(): BelongsTo  { return $this->belongsTo(User::class, 'approved_by'); }

    public function isEditable(): bool { return $this->status === 'draft'; }
    public function isReceivable(): bool { return in_array($this->status, self::RECEIVABLE, true); }

    public function statusBadge(): string
    {
        [$label, $tone] = self::STATUSES[$this->status] ?? [$this->status, ''];

        return '<span class="badge' . ($tone ? ' badge-' . $tone : '') . '">' . e($label) . '</span>';
    }

    public function getAuditLabel(): string
    {
        return $this->number;
    }
}
