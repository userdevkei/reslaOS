<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmployeePayItem extends Model
{
    use Auditable, HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array { return ['amount' => 'decimal:2', 'balance' => 'decimal:2', 'is_active' => 'boolean']; }

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function item(): BelongsTo { return $this->belongsTo(PayItem::class, 'pay_item_id'); }

    public function appliesTo(string $period): bool
    {
        return $this->is_active && $this->start_period <= $period && ($this->end_period === null || $this->end_period >= $period)
            && ($this->balance === null || (float) $this->balance > 0);
    }
}
