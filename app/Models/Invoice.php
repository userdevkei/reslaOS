<?php

namespace App\Models;

use App\Models\Concerns\BranchScoped;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M009 tax invoice or credit note (type). Balance is maintained from allocations by InvoiceService::refreshBalance(). */
class Invoice extends Model
{
    use Auditable, HasStringId, BranchScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['invoice_date' => 'date', 'due_date' => 'date', 'subtotal' => 'decimal:2', 'tax_total' => 'decimal:2', 'total' => 'decimal:2',
                'allocated' => 'decimal:2', 'balance' => 'decimal:2', 'etims_sent_at' => 'datetime', 'issued_at' => 'datetime', 'emailed_at' => 'datetime',
                'etims_attempts' => 'integer'];
    }

    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function order(): BelongsTo { return $this->belongsTo(SalesOrder::class, 'sales_order_id'); }
    public function delivery(): BelongsTo { return $this->belongsTo(SalesDelivery::class, 'sales_delivery_id'); }
    public function serviceJob(): BelongsTo { return $this->belongsTo(ServiceJob::class, 'service_job_id'); }
    public function original(): BelongsTo { return $this->belongsTo(self::class, 'original_invoice_id'); }
    public function vehicleDeal(): BelongsTo { return $this->belongsTo(VehicleDeal::class); }
    public function creditNotes(): HasMany { return $this->hasMany(self::class, 'original_invoice_id')->where('type', 'credit_note'); }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function lines(): HasMany { return $this->hasMany(InvoiceLine::class)->orderBy('line_no'); }
    public function allocations(): HasMany { return $this->hasMany(Allocation::class)->where('status', 'active'); }
    public function usedAllocations(): HasMany { return $this->hasMany(Allocation::class, 'credit_note_id')->where('status', 'active'); }
    public function submissions(): HasMany { return $this->hasMany(EtimsSubmission::class)->latest('created_at'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function issuer(): BelongsTo { return $this->belongsTo(User::class, 'issued_by'); }

    public function scopeInvoices(Builder $q): Builder { return $q->where('type', 'invoice'); }
    public function scopeOpen(Builder $q): Builder { return $q->where('type', 'invoice')->whereIn('status', ['issued', 'partially_paid'])->where('balance', '>', 0); }

    public function isCredit(): bool { return $this->type === 'credit_note'; }
    public function isIssued(): bool { return in_array($this->status, ['issued', 'partially_paid', 'paid'], true); }
    public function daysOverdue(): int { return $this->due_date && $this->balance > 0 ? max(0, (int) $this->due_date->diffInDays(today(), false)) : 0; }
    public function label(): string { return ($this->isCredit() ? 'Credit note ' : 'Invoice ') . $this->number; }

    public function statusBadge(): string
    {
        [$l, $t] = match ($this->status) {
            'pending' => ['Pending approval', 'warning'], 'issued' => [$this->isCredit() ? 'Issued' : 'Unpaid', $this->isCredit() ? 'info' : ($this->daysOverdue() ? 'danger' : 'info')],
            'partially_paid' => ['Part paid', 'warning'], 'paid' => [$this->isCredit() ? 'Used' : 'Paid', 'success'], 'cancelled' => ['Cancelled', ''], default => ['Draft', ''],
        };

        return '<span class="badge' . ($t ? ' badge-' . $t : '') . '">' . e($l) . '</span>';
    }

    public function etimsBadge(): string
    {
        [$l, $t] = match ($this->etims_status) {
            'transmitted' => ['eTIMS ✓', 'success'], 'pending' => ['eTIMS pending', 'warning'], 'failed' => ['eTIMS failed', 'danger'], 'manual' => ['eTIMS: enter CU no.', 'warning'],
            default => ['Not sent', ''],
        };

        return '<span class="badge' . ($t ? ' badge-' . $t : '') . '">' . e($l) . '</span>';
    }

    public function getAuditLabel(): string { return $this->label(); }
}
