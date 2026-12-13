<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankImport extends Model
{
    use HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array { return ['period_from' => 'date', 'period_to' => 'date', 'closing_balance' => 'decimal:2']; }

    public function account(): BelongsTo { return $this->belongsTo(BankAccount::class, 'bank_account_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
}
