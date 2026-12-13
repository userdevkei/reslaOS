<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BankLine extends Model
{
    use HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array { return ['txn_date' => 'date', 'amount' => 'decimal:2', 'balance' => 'decimal:2', 'matched_at' => 'datetime']; }

    public function account(): BelongsTo { return $this->belongsTo(BankAccount::class, 'bank_account_id'); }
    public function payments(): HasMany { return $this->hasMany(Payment::class); }
    public function matcher(): BelongsTo { return $this->belongsTo(User::class, 'matched_by'); }
}
