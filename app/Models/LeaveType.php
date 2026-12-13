<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LeaveType extends Model
{
    use Auditable, HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['days_per_year' => 'decimal:2', 'working_days' => 'boolean', 'pay_rate' => 'decimal:2', 'carry_forward_max' => 'decimal:2',
                'requires_document' => 'boolean', 'allow_negative' => 'boolean', 'is_active' => 'boolean'];
    }

    public function payLabel(): string
    {
        return match (true) { (float) $this->pay_rate >= 1 => 'Full pay', (float) $this->pay_rate <= 0 => 'Unpaid', default => rtrim(rtrim(number_format((float) $this->pay_rate * 100, 1), '0'), '.') . '% pay' };
    }
}
