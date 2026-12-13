<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Conversation extends Model
{
    use HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime', 'last_inbound_at' => 'datetime', 'last_whatsapp_inbound_at' => 'datetime', 'unread' => 'integer'];
    }

    public function party(): BelongsTo { return $this->belongsTo(Party::class); }
    public function assignee(): BelongsTo { return $this->belongsTo(User::class, 'assigned_to'); }
    public function lead(): BelongsTo { return $this->belongsTo(Lead::class); }
    public function messages(): HasMany { return $this->hasMany(ConversationMessage::class)->orderBy('occurred_at'); }

    public function whatsappWindowOpen(): bool
    {
        return $this->last_whatsapp_inbound_at && $this->last_whatsapp_inbound_at->gt(now()->subHours((int) config('crm.conversations.whatsapp_window_hours', 24)));
    }
}
