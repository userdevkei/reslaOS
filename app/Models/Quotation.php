<?php

namespace App\Models;

use App\Models\Concerns\BranchScoped;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M007 quotation version. Editable only in draft; frozen (snapshot + SHA-256) when sent. */
class Quotation extends Model
{
    use Auditable, HasStringId, BranchScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'quote_date' => 'date', 'valid_until' => 'date', 'sent_at' => 'datetime', 'emailed_at' => 'datetime', 'version' => 'integer', 'below_floor' => 'boolean',
            'subtotal' => 'decimal:2', 'discount_total' => 'decimal:2', 'tax_total' => 'decimal:2', 'total' => 'decimal:2', 'snapshot' => 'array',
        ];
    }

    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function vehicle(): BelongsTo { return $this->belongsTo(CustomerVehicle::class, 'vehicle_id'); }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function warehouse(): BelongsTo { return $this->belongsTo(Warehouse::class); }
    public function priceList(): BelongsTo { return $this->belongsTo(PriceList::class); }
    public function previous(): BelongsTo { return $this->belongsTo(self::class, 'previous_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function sender(): BelongsTo { return $this->belongsTo(User::class, 'sent_by'); }
    public function lines(): HasMany { return $this->hasMany(QuotationLine::class)->orderBy('line_no'); }
    public function acceptances(): HasMany { return $this->hasMany(QuotationAcceptance::class)->latest('accepted_at'); }
    public function orders(): HasMany { return $this->hasMany(SalesOrder::class); }

    /** All versions of this quotation number, newest first. */
    public function versions()
    {
        return self::where('number', $this->number)->orderByDesc('version');
    }

    public function isEditable(): bool
    {
        return $this->status === 'draft';
    }

    public function isOpenForAcceptance(): bool
    {
        return in_array($this->status, ['sent', 'partially_accepted'], true) && ! $this->valid_until->endOfDay()->isPast();
    }

    public function reference(): string
    {
        return $this->number . ($this->version > 1 ? ' v' . $this->version : '');
    }

    public function statusBadge(): string
    {
        $s = config("workflows.definitions.quotation.states.{$this->status}", []);
        $tone = $s['tone'] ?? '';

        return '<span class="badge' . ($tone ? ' badge-' . $tone : '') . '">' . e($s['label'] ?? $this->status) . '</span>';
    }

    public function getAuditLabel(): string
    {
        return $this->reference() . ($this->customer ? ' — ' . $this->customer->name : '');
    }

    public function getAuditMeta(): array
    {
        return ['customer_id' => $this->customer_id];
    }
}
