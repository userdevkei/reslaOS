<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M006 supplier. Identity (name, PIN, phone, email, address, contacts) lives on the shared Party (FND-02) and is
 * mirrored here for documents and reports; status follows the 'supplier_onboarding' workflow.
 * Only approved + active suppliers can be put on LPOs or goods receipts.
 */
class Supplier extends Model
{
    use Auditable, HasStringId;

    public const TYPES = [
        'oem_distributor' => 'OEM distributor (e.g. Isuzu East Africa)',
        'local'           => 'Local supplier',
        'import'          => 'Import / overseas',
        'partner'         => 'Partner dealer',
    ];

    public const STATUSES = [
        'draft'     => ['Draft', ''],
        'pending'   => ['Pending approval', 'warning'],
        'approved'  => ['Approved', 'success'],
        'suspended' => ['Suspended', 'warning'],
        'blocked'   => ['Blocked', 'danger'],
    ];

    public const CATEGORIES = [
        'parts'       => 'Spare parts',
        'consumables' => 'Lubricants & consumables',
        'tools'       => 'Tools & equipment',
        'services'    => 'Services',
        'logistics'   => 'Logistics & clearing',
        'other'       => 'Other',
    ];

    protected $guarded = ['id'];

    protected $hidden = ['bank_account_no'];

    protected array $auditRedact = ['bank_account_no'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean', 'vat_registered' => 'boolean', 'payment_terms_days' => 'integer', 'lead_time_days' => 'integer',
            'credit_limit' => 'decimal:2', 'rating' => 'integer', 'approved_at' => 'datetime',
            'bank_account_no' => 'encrypted',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Supplier $s) {
            if ($s->isDirty('status') && $s->status === 'approved') {
                $s->approved_at = now();
                $s->approved_by = auth()->id() ?? $s->approved_by;
            }
        });
    }

    public function party(): BelongsTo { return $this->belongsTo(Party::class); }
    public function purchaseOrders(): HasMany { return $this->hasMany(PurchaseOrder::class); }
    public function receipts(): HasMany { return $this->hasMany(StockDocument::class)->where('type', 'receipt'); }
    public function documents(): HasMany { return $this->hasMany(SupplierDocument::class); }
    public function reviews(): HasMany { return $this->hasMany(SupplierReview::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function approver(): BelongsTo { return $this->belongsTo(User::class, 'approved_by'); }

    /** Approved and active: may appear on LPOs and goods receipts. */
    public function scopeUsable(Builder $q): Builder
    {
        return $q->where('is_active', true)->where('status', 'approved');
    }

    public function canTransact(): bool
    {
        return $this->is_active && $this->status === 'approved';
    }

    public function statusLabel(): string
    {
        return $this->is_active || $this->status !== 'approved' ? (self::STATUSES[$this->status][0] ?? $this->status) : 'Inactive';
    }

    public function statusBadge(): string
    {
        [$label, $tone] = self::STATUSES[$this->status] ?? [$this->status, ''];
        if (! $this->is_active && $this->status === 'approved') {
            [$label, $tone] = ['Inactive', ''];
        }

        return '<span class="badge' . ($tone ? ' badge-' . $tone : '') . '">' . e($label) . '</span>';
    }

    /** Last 4 digits only, for screens. */
    public function maskedAccount(): ?string
    {
        $n = $this->bank_account_no;

        return $n ? str_repeat('•', max(0, strlen($n) - 4)) . substr($n, -4) : null;
    }

    public function getAuditLabel(): string
    {
        return trim("{$this->code} {$this->name}");
    }
}
