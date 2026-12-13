<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use LogicException;

/**
 * Read-only model. Entries are written exclusively by App\Services\Audit\Auditor.
 *
 * @property string $id
 * @property int    $seq
 */
class AuditLog extends Model
{
    use HasStringId;

    public $timestamps = false;

    protected $guarded = ['*'];

    /** event => [label, badge tone] */
    public const EVENTS = [
        'created'             => ['Created', 'success'],
        'updated'             => ['Updated', 'info'],
        'deleted'             => ['Deleted', 'danger'],
        'restored'            => ['Restored', 'info'],
        'settings.updated'    => ['Settings changed', 'info'],
        'auth.login'          => ['Signed in', 'neutral'],
        'auth.logout'         => ['Signed out', 'neutral'],
        'auth.failed'         => ['Failed sign-in', 'warning'],
        'auth.lockout'        => ['Locked out', 'danger'],
        'auth.blocked'        => ['Blocked sign-in', 'danger'],
        'auth.password_reset' => ['Password reset', 'warning'],
        'export'              => ['Export', 'neutral'],
        'employee.user_linked'          => ['Login linked to employee', 'info'],
        'employee.user_unlinked'        => ['Login unlinked from employee', 'warning'],
        'employee.bank_change_approved' => ['Bank details changed', 'warning'],
        'employee.bank_change_rejected' => ['Bank change rejected', 'neutral'],
        'employee.login_disabled'       => ['Login disabled on exit', 'warning'],
        'leave.adjusted'                => ['Leave balance adjusted', 'info'],
        'payroll.calculated'            => ['Payroll calculated', 'info'],
        'payroll.reopened'              => ['Payroll reopened', 'warning'],
        'backup.succeeded'              => ['Backup taken', 'success'],
        'backup.failed'                 => ['Backup failed', 'danger'],
        'backup.restore_test_passed'    => ['Restore test passed', 'success'],
        'backup.restore_test_failed'    => ['Restore test failed', 'danger'],
        'user.roles_updated'       => ['Roles changed', 'info'],
        'user.reset_link_sent'     => ['Reset link sent', 'neutral'],
        'role.permissions_updated' => ['Permissions changed', 'info'],
        'integration.updated'      => ['Integration changed', 'info'],
        'integration.tested'       => ['Integration tested', 'neutral'],
        'integration.webhook_reprocessed' => ['Webhook re-queued', 'neutral'],
        'api_client.rotated'       => ['API key rotated', 'warning'],
        'mpesa.stk_requested'      => ['M-Pesa request', 'info'],
        'product.imported'         => ['Products imported', 'info'],
        'profile.password_changed' => ['Password changed', 'warning'],
        'profile.sessions_revoked' => ['Sessions signed out', 'warning'],
        'party.merged'             => ['Parties merged', 'warning'],
        'evidence.uploaded'        => ['Evidence uploaded', 'info'],
        'evidence.integrity_failed' => ['Evidence tampered', 'danger'],
        'evidence.voided'          => ['Evidence voided', 'warning'],
        'supplier.document_verified' => ['Document verified', 'success'],
        'supplier.document_rejected' => ['Document rejected', 'warning'],
        'supplier.document_expired'  => ['Document expired', 'warning'],
        'quotation.accepted'         => ['Quotation accepted', 'success'],
        'consent.granted'            => ['Consent granted', 'success'],
        'consent.withdrawn'          => ['Consent withdrawn', 'warning'],
    ];

    protected function casts(): array
    {
        return [
            'seq'        => 'integer',
            'old_values' => 'array',
            'new_values' => 'array',
            'meta'       => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit log entries are append-only.'));
        static::deleting(fn () => throw new LogicException('Audit log entries are append-only.'));
    }

    public static function eventOptions(): array
    {
        return array_map(fn (array $e) => $e[0], self::EVENTS);
    }

    public function causer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'causer_id');
    }

    protected function eventLabel(): Attribute
    {
        return Attribute::get(fn () => self::EVENTS[$this->event][0] ?? Str::headline(str_replace('.', ' ', $this->event)));
    }

    protected function eventTone(): Attribute
    {
        return Attribute::get(fn () => self::EVENTS[$this->event][1] ?? 'neutral');
    }

    protected function subjectName(): Attribute
    {
        return Attribute::get(fn () => match (true) {
            $this->subject_type === null       => null,
            class_exists($this->subject_type)  => Str::headline(class_basename($this->subject_type)),
            default                            => Str::headline($this->subject_type),
        });
    }

    /** Field names that changed (union of before/after). */
    public function changedFields(): array
    {
        return array_values(array_unique(array_merge(
            array_keys($this->old_values ?? []),
            array_keys($this->new_values ?? []),
        )));
    }

    /** Human-readable value for tables / CSV. Null stays null so views can show a dash. */
    public static function display(mixed $value): ?string
    {
        return match (true) {
            $value === null  => null,
            is_bool($value)  => $value ? 'true' : 'false',
            is_array($value) => json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            default          => (string) $value,
        };
    }
}
