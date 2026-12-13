<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One stock operation document: opening stock, goods receipt (GRN), adjustment, transfer, count or issue.
 * Its lines change stock only when it is POSTED (through App\Services\Stock\StockLedger); after that it is read-only.
 */
class StockDocument extends Model
{
    use Auditable, HasStringId, \App\Models\Concerns\GuardsStatus;   // BR14

    /** status => [label, tone] (not every type uses every status) */
    public const STATUSES = [
        'draft'      => ['Draft', ''],
        'counting'   => ['Counting', 'info'],
        'submitted'  => ['Awaiting approval', 'warning'],
        'dispatched' => ['In transit', 'info'],
        'posted'     => ['Posted', 'success'],
        'received'   => ['Received', 'success'],
        'short'      => ['Received short', 'warning'],
        'cancelled'  => ['Cancelled', 'danger'],
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'document_date' => 'date',
            'exchange_rate' => 'decimal:6',
            'value'         => 'decimal:2',
            'blind'         => 'boolean',
            'submitted_at'  => 'datetime',
            'approved_at'   => 'datetime',
            'posted_at'     => 'datetime',
            'received_at'   => 'datetime',
            'cancelled_at'  => 'datetime',
        ];
    }

    public function lines(): HasMany           { return $this->hasMany(StockDocumentLine::class)->orderBy('line_no'); }
    public function warehouse(): BelongsTo     { return $this->belongsTo(Warehouse::class); }
    public function toWarehouse(): BelongsTo   { return $this->belongsTo(Warehouse::class, 'to_warehouse_id'); }
    public function supplier(): BelongsTo      { return $this->belongsTo(Supplier::class); }
    public function purchaseOrder(): BelongsTo { return $this->belongsTo(PurchaseOrder::class); }
    public function creator(): BelongsTo       { return $this->belongsTo(User::class, 'created_by'); }
    public function submitter(): BelongsTo     { return $this->belongsTo(User::class, 'submitted_by'); }
    public function approver(): BelongsTo      { return $this->belongsTo(User::class, 'approved_by'); }
    public function poster(): BelongsTo        { return $this->belongsTo(User::class, 'posted_by'); }
    public function receiver(): BelongsTo      { return $this->belongsTo(User::class, 'received_by'); }

    public function typeConfig(): array
    {
        return config('stock_documents.types.' . $this->type, []);
    }

    public function typeLabel(): string
    {
        return $this->typeConfig()['singular'] ?? ucfirst($this->type);
    }

    /** Lines can be edited (draft; counts also while counting). */
    public function isEditable(): bool
    {
        return in_array($this->status, $this->type === 'count' ? ['draft', 'counting'] : ['draft'], true);
    }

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
