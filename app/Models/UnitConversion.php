<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UnitConversion extends Model
{
    use Auditable, HasStringId;

    protected $table = 'unit_conversions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['factor' => 'decimal:6'];
    }

    public function fromUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'from_unit_id');
    }

    public function toUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'to_unit_id');
    }

    public function getAuditLabel(): string
    {
        return '1 ' . $this->fromUnit?->code . ' = ' . rtrim(rtrim((string) $this->factor, '0'), '.') . ' ' . $this->toUnit?->code;
    }
}
