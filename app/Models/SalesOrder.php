<?php

namespace App\Models;

use App\Models\Concerns\BranchScoped;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M008 sales order: only accepted quotation lines; stock held through reservations (source_type 'order'). */
class SalesOrder extends Model
{
    use Auditable, HasStringId, BranchScoped;

    public const FULFILMENT = [
        'unallocated'         => ['Not allocated', ''],
        'partially_allocated' => ['Part allocated', 'warning'],
        'allocated'           => ['Allocated', 'info'],
        'partially_delivered' => ['Part delivered', 'info'],
        'delivered'           => ['Delivered', 'success'],
    ];

    public const OPEN = ['draft', 'pending_approval', 'confirmed'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'order_date' => 'date', 'required_date' => 'date', 'confirmed_at' => 'datetime', 'confirmation_emailed_at' => 'datetime', 'amount_tendered' => 'decimal:2', 'completion_emailed_at' => 'datetime', 'credit_days' => 'integer',
            'subtotal' => 'decimal:2', 'discount_total' => 'decimal:2', 'tax_total' => 'decimal:2', 'total' => 'decimal:2', 'credit_excess' => 'decimal:2',
        ];
    }

    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function quotation(): BelongsTo { return $this->belongsTo(Quotation::class); }
    public function acceptance(): BelongsTo { return $this->belongsTo(QuotationAcceptance::class, 'acceptance_id'); }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function warehouse(): BelongsTo { return $this->belongsTo(Warehouse::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function confirmer(): BelongsTo { return $this->belongsTo(User::class, 'confirmed_by'); }
    public function lines(): HasMany { return $this->hasMany(SalesOrderLine::class)->orderBy('line_no'); }
    public function deliveries(): HasMany { return $this->hasMany(SalesDelivery::class)->latest('delivery_date'); }

    public function reservations()
    {
        return StockReservation::where('source_type', 'order')->whereIn('source_reference', $this->lines()->pluck('id'));
    }

    public function statusBadge(): string
    {
        $s = config("workflows.definitions.sales_order.states.{$this->status}", []);
        $tone = $s['tone'] ?? '';

        return '<span class="badge' . ($tone ? ' badge-' . $tone : '') . '">' . e($s['label'] ?? $this->status) . '</span>';
    }

    public function fulfilmentBadge(): string
    {
        [$label, $tone] = self::FULFILMENT[$this->fulfilment] ?? [$this->fulfilment, ''];

        return '<span class="badge' . ($tone ? ' badge-' . $tone : '') . '">' . e($label) . '</span>';
    }

    public function getAuditLabel(): string
    {
        return $this->number . ($this->customer ? ' — ' . $this->customer->name : '');
    }

    public function getAuditMeta(): array
    {
        return ['customer_id' => $this->customer_id];
    }

    public function isCounter(): bool { return $this->source === 'counter'; }

    /** "Quotation Q-…" or "Counter sale" — for headers, lists and PDFs. */
    public function originLabel(): string
    {
        return $this->quotation_id ? 'Quotation ' . ($this->quotation?->reference() ?? '') : 'Counter sale';
    }
}
