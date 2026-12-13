<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerCreditRequest extends Model
{
    use Auditable, HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['current_limit' => 'decimal:2', 'requested_limit' => 'decimal:2', 'current_days' => 'integer', 'requested_days' => 'integer'];
    }

    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }

    public function getAuditLabel(): string
    {
        return "{$this->number} " . ($this->customer?->name ?? '');
    }

    public function getAuditMeta(): array
    {
        return ['customer_id' => $this->customer_id];
    }
}
