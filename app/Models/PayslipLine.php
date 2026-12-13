<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayslipLine extends Model
{
    use HasStringId;

    protected $guarded = ['id'];
    public $timestamps = false;

    protected function casts(): array { return ['amount' => 'decimal:2', 'quantity' => 'decimal:2', 'rate' => 'decimal:4']; }

    public function payslip(): BelongsTo { return $this->belongsTo(Payslip::class); }
}
