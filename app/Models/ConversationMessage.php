<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConversationMessage extends Model
{
    use HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'call_seconds' => 'integer', 'captured' => 'boolean'];
    }

    public function conversation(): BelongsTo { return $this->belongsTo(Conversation::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function commChannel(): BelongsTo { return $this->belongsTo(CommChannel::class); }
    public function outbound(): BelongsTo { return $this->belongsTo(OutboundMessage::class, 'outbound_message_id'); }

    /** Delivery state: outbound messages follow the provider's receipts. */
    public function liveStatus(): string
    {
        return $this->outbound?->status ?? $this->status;
    }
}
