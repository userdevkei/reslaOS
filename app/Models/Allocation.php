<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Allocation extends Model
{
    use Auditable, HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array { return ['amount' => 'decimal:2', 'reversed_at' => 'datetime']; }

    public function invoice(): BelongsTo { return $this->belongsTo(Invoice::class); }
    public function payment(): BelongsTo { return $this->belongsTo(Payment::class); }
    public function creditNote(): BelongsTo { return $this->belongsTo(Invoice::class, 'credit_note_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }

    public function sourceLabel(): string { return $this->payment ? 'Receipt ' . $this->payment->number : 'Credit note ' . ($this->creditNote?->number ?? ''); }
}
