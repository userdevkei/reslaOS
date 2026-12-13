<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M015 collection activity on a customer account (calls, promises to pay, disputes). */
class CollectionNote extends Model
{
    use HasStringId;

    protected $guarded = ['id'];

    public const KINDS = ['call' => 'Call', 'sms' => 'SMS', 'whatsapp' => 'WhatsApp', 'email' => 'Email', 'visit' => 'Visit', 'promise' => 'Promise to pay',
                          'dispute' => 'Dispute', 'statement' => 'Statement sent'];

    protected function casts(): array { return ['promise_date' => 'date', 'promise_amount' => 'decimal:2', 'next_action_on' => 'date']; }

    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
}
