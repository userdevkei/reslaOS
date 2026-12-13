<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M011 customer: commercial terms on top of the shared Party (identity, contacts). */
class Customer extends Model
{
    use Auditable, HasStringId;

    public const STATUSES = ['active' => ['Active', 'success'], 'on_hold' => ['On hold', 'warning'], 'blocked' => ['Blocked', 'danger']];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'credit_limit' => 'decimal:2', 'credit_days' => 'integer',
            'consent_sms' => 'boolean', 'consent_email' => 'boolean', 'consent_whatsapp' => 'boolean', 'consent_updated_at' => 'datetime',
        ];
    }

    public function party(): BelongsTo { return $this->belongsTo(Party::class); }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function accountManager(): BelongsTo { return $this->belongsTo(User::class, 'account_manager_id'); }
    public function priceList(): BelongsTo { return $this->belongsTo(PriceList::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function portalUsers(): HasMany { return $this->hasMany(User::class); }
    public function vehicles(): HasMany { return $this->hasMany(CustomerVehicle::class)->orderByDesc('is_active')->orderBy('registration'); }
    public function notesLog(): HasMany { return $this->hasMany(CustomerNote::class)->latest(); }
    public function prices(): HasMany { return $this->hasMany(CustomerPrice::class); }
    public function creditRequests(): HasMany { return $this->hasMany(CustomerCreditRequest::class)->latest(); }
    public function quotations(): HasMany { return $this->hasMany(Quotation::class); }
    public function orders(): HasMany { return $this->hasMany(SalesOrder::class); }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('status', 'active');
    }

    public function isCredit(): bool
    {
        return $this->payment_mode === 'credit' && (float) $this->credit_limit > 0;
    }

    public function termsLabel(): string
    {
        return $this->isCredit() ? "Credit · {$this->credit_days} days · KES " . number_format((float) $this->credit_limit, 0) : 'Cash';
    }

    public function statusBadge(): string
    {
        [$label, $tone] = self::STATUSES[$this->status] ?? [$this->status, ''];

        return '<span class="badge' . ($tone ? ' badge-' . $tone : '') . '"' . ($this->status_reason ? ' title="' . e($this->status_reason) . '"' : '') . '>' . e($label) . '</span>';
    }

    public function typeLabel(): string
    {
        return config("sales.customer_types.{$this->type}", $this->type);
    }

    public function getAuditLabel(): string
    {
        return "{$this->code} {$this->name}";
    }
}
