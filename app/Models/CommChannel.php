<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** An employee's company mailbox or company phone — an official, captured communication channel (M016). */
class CommChannel extends Model
{
    use HasStringId;

    public const PROVIDERS = [
        'mailbox' => ['graph' => 'Microsoft 365 (Graph)', 'gmail' => 'Google Workspace (Gmail API)', 'imap' => 'IMAP/SMTP (cPanel, other)'],
        'phone'   => ['capture_app' => 'Capture app on the phone'],
    ];

    protected $guarded = ['id'];

    protected $hidden = ['secret', 'device_token_hash'];

    protected function casts(): array
    {
        return ['secret' => 'encrypted', 'cursor' => 'array', 'capture_sms' => 'boolean', 'capture_calls' => 'boolean', 'capture_whatsapp' => 'boolean',
            'is_active' => 'boolean', 'device_seen_at' => 'datetime', 'last_synced_at' => 'datetime', 'consent_at' => 'datetime'];
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function employee(): BelongsTo { return $this->belongsTo(Employee::class)->withoutGlobalScopes(); }

    public function isMailbox(): bool { return $this->kind === 'mailbox'; }

    /** Capturing a personal device needs the employee's recorded acknowledgement (Data Protection Act). */
    public function captureAllowed(): bool
    {
        return $this->is_active && ($this->ownership === 'company' || $this->consent_at !== null);
    }

    /** Issue a new device token (shown once). */
    public function issueDeviceToken(): string
    {
        $token = 'rcap_' . Str::random(40);
        $this->forceFill(['device_token_hash' => hash('sha256', $token)])->save();

        return $token;
    }

    public static function forDeviceToken(?string $token): ?self
    {
        return $token ? static::where('device_token_hash', hash('sha256', $token))->where('kind', 'phone')->first() : null;
    }

    public function label(): string
    {
        return ($this->isMailbox() ? 'Mailbox ' : 'Phone ') . $this->address;
    }
}
