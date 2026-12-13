<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MpesaTransaction extends Model
{
    use HasStringId;

    protected $guarded = [];

    public const STATUS_TONES = [
        'pending'   => 'warning',
        'completed' => 'success',
        'failed'    => 'danger',
        'cancelled' => 'neutral',
    ];

    protected function casts(): array
    {
        return [
            'amount'           => 'decimal:2',
            'paid_amount'      => 'decimal:2',
            'result_code'      => 'integer',
            'transaction_time' => 'datetime',
            'raw_callback'     => 'array',
        ];
    }

    public function initiator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by')->withTrashed();
    }

    public function apiClient(): BelongsTo
    {
        return $this->belongsTo(ApiClient::class);
    }

    public function statusTone(): string
    {
        return self::STATUS_TONES[$this->status] ?? 'neutral';
    }
}
