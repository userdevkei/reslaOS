<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An address Brevo will not deliver to (bounced, invalid, blocked or complained). Unsubscribes only stop marketing (consent_suppressions). */
class EmailSuppression extends Model
{
    use HasStringId;

    public const REASONS = [
        'hard_bounce'   => ['Hard bounce', 'danger', 'The mailbox does not exist or rejects mail permanently.'],
        'invalid_email' => ['Invalid address', 'danger', 'The address is not a valid email address.'],
        'blocked'       => ['Blocked by Brevo', 'warning', 'Brevo refused to send (earlier bounce, complaint or unsubscribe).'],
        'spam'          => ['Spam complaint', 'danger', 'The recipient marked an email as spam. Marketing consent was withdrawn.'],
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['first_event_at' => 'datetime', 'last_event_at' => 'datetime', 'released_at' => 'datetime'];
    }

    public function releaser(): BelongsTo { return $this->belongsTo(User::class, 'released_by'); }

    public function scopeActive(Builder $q): Builder { return $q->whereNull('released_at'); }

    public static function activeFor(?string $email): ?self
    {
        $e = \App\Services\Parties\PartyMatcher::email($email);

        return $e ? static::active()->where('email', $e)->first() : null;
    }

    public function badge(): string
    {
        [$l, $t, $h] = self::REASONS[$this->reason] ?? [$this->reason, '', ''];

        return '<span class="badge badge-' . $t . '" title="' . e($h . ($this->detail ? ' ' . $this->detail : '')) . '">Email: ' . e($l) . '</span>';
    }
}
