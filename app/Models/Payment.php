<?php

namespace App\Models;

use App\Models\Concerns\BranchScoped;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M010 money received from a customer. Never edited: reversed with a reason. */
class Payment extends Model
{
    use Auditable, HasStringId, BranchScoped;

    protected $guarded = ['id'];

    public const METHODS = ['cash' => 'Cash', 'mpesa' => 'M-Pesa', 'card' => 'Card', 'cheque' => 'Cheque', 'bank' => 'Bank transfer / EFT', 'other' => 'Other'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'allocated' => 'decimal:2', 'unallocated' => 'decimal:2', 'received_on' => 'date', 'reversed_at' => 'datetime', 'emailed_at' => 'datetime'];
    }

    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function allocations(): HasMany { return $this->hasMany(Allocation::class)->where('status', 'active'); }
    public function mpesa(): BelongsTo { return $this->belongsTo(MpesaTransaction::class, 'mpesa_transaction_id'); }
    public function receiver(): BelongsTo { return $this->belongsTo(User::class, 'received_by'); }
    public function reverser(): BelongsTo { return $this->belongsTo(User::class, 'reversed_by'); }

    public function methodLabel(): string { return self::METHODS[$this->method] ?? $this->method; }

    public function statusBadge(): string
    {
        if ($this->status === 'reversed') {
            return '<span class="badge badge-danger">Reversed</span>';
        }

        return (float) $this->unallocated > 0.004 ? '<span class="badge badge-warning">On account ' . number_format((float) $this->unallocated, 2) . '</span>' : '<span class="badge badge-success">Allocated</span>';
    }

    public function getAuditLabel(): string { return "Receipt {$this->number}"; }
}
