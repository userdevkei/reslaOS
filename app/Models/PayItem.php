<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayItem extends Model
{
    use Auditable, HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_system' => 'boolean', 'taxable' => 'boolean', 'cash' => 'boolean', 'statutory_base' => 'boolean', 'deduct_from_pay' => 'boolean',
                'is_loan' => 'boolean', 'is_active' => 'boolean'];
    }

    /** Named byCode, not code(): a method named like a column is treated by Eloquent as a relation and called with no arguments. */
    public static function byCode(string $code): ?self
    {
        static $memo = [];

        return $memo[$code] ??= static::where('code', $code)->first();
    }

    public function treatmentLabel(): string
    {
        return match ($this->tax_treatment) {
            'pension' => 'Pension (pre-tax, cap with NSSF)', 'mortgage' => 'Mortgage interest (pre-tax, capped)', 'prmf' => 'PRMF (pre-tax, capped)',
            'insurance' => 'Insurance relief 15%', default => $this->kind === 'earning' ? ($this->cash ? ($this->taxable ? 'Taxable cash' : 'Non-taxable cash') : 'Non-cash benefit') : 'After tax',
        };
    }
}
