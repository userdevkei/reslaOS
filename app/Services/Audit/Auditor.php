<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use BackedEnum;
use DateTimeInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Records "who did what, when, from where, and what changed".
 *
 * Writes happen AFTER the surrounding DB transaction commits, so rolled-back work is never
 * logged and the chain lock is held only for a few milliseconds.
 */
class Auditor
{
    public const REDACTED = '[redacted]';

    /** Field names (or *_suffix) whose values are never stored. */
    private const ALWAYS_REDACT = [
        'password', 'password_confirmation', 'remember_token', 'token', 'secret',
        'api_key', 'api_token', 'client_secret', 'two_factor_secret', 'two_factor_recovery_codes',
    ];

    private const NEVER_DIFF = ['created_at', 'updated_at'];

    private const MAX_VALUE_LENGTH = 2000;

    private bool $enabled = true;

    /** Run $callback without recording anything (imports, seeding large data sets). */
    public function withoutAuditing(callable $callback): mixed
    {
        $previous = $this->enabled;
        $this->enabled = false;

        try {
            return $callback();
        } finally {
            $this->enabled = $previous;
        }
    }

    /**
     * @param Model|array{type?:string,id?:string|int|null,label?:string|null}|null $subject
     */
    public function record(
        string $event,
        string $description,
        Model|array|null $subject = null,
        array $old = [],
        array $new = [],
        array $meta = [],
        ?Authenticatable $causer = null,
    ): void {
        if (! $this->enabled) {
            return;
        }

        $causer ??= $this->currentUser();
        if ($causer instanceof \App\Models\User && ! $causer->is_platform_admin && ! str_starts_with($event, 'break_glass.')
            && ($bg = app(\App\Services\Access\AccessService::class)->breakGlass($causer))) {
            $meta['break_glass'] = $bg->id;   // X-05: flagged on every action
            \App\Models\BreakGlassSession::whereKey($bg->id)->increment('actions');
        }
        [$type, $id, $label] = $this->resolveSubject($subject);
        $request = app()->runningInConsole() ? null : request();

        // BR21: every entry carries its source, branch scope and the evidence behind it.
        $meta['source'] ??= AuditContext::current();
        if (! array_key_exists('branch_id', $meta)) {
            $branch = $subject instanceof Model ? ($subject->getAttribute('branch_id') ?? null) : null;
            if (! $branch && $causer instanceof \App\Models\User) {
                $branch = rescue(fn () => $causer->branches()->value('branches.id'), null, false);
            }
            if ($branch) {
                $meta['branch_id'] = (string) $branch;
            }
        }
        if (! array_key_exists('evidence_file_id', $meta) && $subject instanceof Model && ($ev = $subject->getAttribute('evidence_file_id'))) {
            $meta['evidence_file_id'] = (string) $ev;
        }

        $payload = [
            'event'         => $this->cut($event, 40),
            'description'   => $this->cut($description, 255),
            'subject_type'  => $this->cut($type, 120),
            'subject_id'    => $this->cut($id === null ? null : (string) $id, 40),
            'subject_label' => $this->cut($label, 190),
            'causer_id'     => $causer?->getAuthIdentifier(),
            'causer_name'   => $causer ? $this->cut((string) ($causer->name ?? ''), 190) : $this->apiClientName($request),
            'causer_email'  => $causer ? $this->cut((string) ($causer->email ?? ''), 150) : null,
            'old_values'    => AuditHasher::encode($this->clean($old)),
            'new_values'    => AuditHasher::encode($this->clean($new)),
            'meta'          => AuditHasher::encode($this->clean($meta)),
            'ip_address'    => $request?->ip(),
            'user_agent'    => $this->cut($request?->userAgent(), 255),
            'url'           => $this->cut($request?->url(), 500),      // no query string: may carry tokens
            'method'        => $request?->method(),
            'route'         => $this->cut($request?->route()?->getName(), 120),
            'channel'       => match (true) {
                $request === null              => 'console',
                $request->is('api/*')          => 'api',
                $request->is('webhooks/*')     => 'webhook',
                default                        => 'web',
            },
            'request_id'    => $this->requestId(),
            'created_at'    => now('UTC')->format('Y-m-d H:i:s.u'),
        ];

        DB::afterCommit(fn () => $this->write($payload));
    }

    /** Called by the Auditable trait. */
    public function modelEvent(string $event, Model $model): void
    {
        $exclude = array_flip(array_merge(
            self::NEVER_DIFF,
            [$model->getKeyName()],
            method_exists($model, 'getAuditExclude') ? $model->getAuditExclude() : [],
        ));

        $old = [];
        $new = [];

        switch ($event) {
            case 'created':
                $new = $model->getAttributes();
                break;
            case 'updated':
                foreach ($model->getChanges() as $key => $value) {
                    $new[$key] = $value;
                    $old[$key] = $model->getRawOriginal($key);
                }
                break;
            case 'deleted':
                $old = $model->getRawOriginal() ?: $model->getAttributes();
                break;
            case 'restored':
                $new = ['deleted_at' => null];
                break;
        }

        $old = array_diff_key($old, $exclude);
        $new = array_diff_key($new, $exclude);

        if ($event === 'updated' && $new === []) {
            return; // only excluded/noise fields changed
        }

        foreach (method_exists($model, 'getAuditRedact') ? $model->getAuditRedact() : [] as $field) {
            if (array_key_exists($field, $old)) $old[$field] = self::REDACTED;
            if (array_key_exists($field, $new)) $new[$field] = self::REDACTED;
        }

        $type  = Str::headline(class_basename($model));
        $label = method_exists($model, 'getAuditLabel') ? $model->getAuditLabel() : (string) $model->getKey();

        $description = match ($event) {
            'created'  => "Created {$type} {$label}",
            'updated'  => "Updated {$type} {$label}: " . implode(', ', array_keys($new)),
            'deleted'  => "Deleted {$type} {$label}",
            'restored' => "Restored {$type} {$label}",
            default    => ucfirst($event) . " {$type} {$label}",
        };

        // Child records (e.g. a product's numbers) can name their parent so they show in its history.
        $meta = method_exists($model, 'getAuditMeta') ? (array) $model->getAuditMeta() : [];

        $this->record($event, $description, $model, $old, $new, $meta);
    }

    /* ------------------------------------------------------------------ */

    private function write(array $payload): void
    {
        try {
            DB::transaction(function () use ($payload) {
                // Single head row serialises appends, so the chain never forks under concurrency.
                $head = DB::table('audit_chain')->where('id', 'main')->lockForUpdate()->first();
                if (! $head) {
                    throw new RuntimeException('audit_chain head row missing — run migrations.');
                }

                $row = ['id' => AuditLog::generateStringId(), 'seq' => (int) $head->last_seq + 1, 'prev_hash' => $head->last_hash] + $payload;
                $row['hash'] = AuditHasher::hash($row);

                DB::table('audit_logs')->insert($row);
                DB::table('audit_chain')->where('id', 'main')->update([
                    'last_seq'   => $row['seq'],
                    'last_hash'  => $row['hash'],
                    'updated_at' => $payload['created_at'],
                ]);
            });
        } catch (Throwable $e) {
            // Never break the user's (already committed) action; make the failure loud instead.
            report($e);
            Log::critical('Audit write failed', ['payload' => $payload, 'error' => $e->getMessage()]);
        }
    }

    private function resolveSubject(Model|array|null $subject): array
    {
        if ($subject instanceof Model) {
            $label = method_exists($subject, 'getAuditLabel') ? $subject->getAuditLabel() : null;
            return [$subject->getMorphClass(), $subject->getKey(), $label];
        }

        if (is_array($subject)) {
            return [$subject['type'] ?? null, $subject['id'] ?? null, $subject['label'] ?? null];
        }

        return [null, null, null];
    }

    /** API calls have no user: show which API key acted. */
    private function apiClientName($request): ?string
    {
        $client = $request?->attributes->get('api_client');

        return $client ? $this->cut('API: ' . $client->name, 190) : null;
    }

    private function currentUser(): ?Authenticatable
    {
        try {
            return auth()->user();
        } catch (Throwable) {
            return null;
        }
    }

    private function requestId(): string
    {
        if (app()->runningInConsole()) {
            return (string) Str::ulid();
        }

        $attributes = request()->attributes;
        if (! $attributes->has('audit_request_id')) {
            $attributes->set('audit_request_id', (string) Str::ulid());
        }

        return $attributes->get('audit_request_id');
    }

    private function clean(array $values): array
    {
        $out = [];
        foreach ($values as $key => $value) {
            if (is_string($key) && in_array($key, self::NEVER_DIFF, true)) {
                continue;
            }
            $out[$key] = is_string($key) && $this->isSensitive($key) ? self::REDACTED : $this->normalise($value);
        }

        return $out;
    }

    private function isSensitive(string $key): bool
    {
        $key = strtolower($key);
        foreach (self::ALWAYS_REDACT as $sensitive) {
            if ($key === $sensitive || str_ends_with($key, '_' . $sensitive)) {
                return true;
            }
        }

        return false;
    }

    private function normalise(mixed $value): mixed
    {
        return match (true) {
            $value instanceof DateTimeInterface => $value->format('Y-m-d H:i:s'),
            $value instanceof BackedEnum        => $value->value,
            is_array($value)                    => $this->clean($value),
            is_object($value)                   => method_exists($value, 'toArray') ? $this->clean($value->toArray()) : (string) json_encode($value),
            is_string($value) && mb_strlen($value) > self::MAX_VALUE_LENGTH => mb_substr($value, 0, self::MAX_VALUE_LENGTH) . '…[truncated]',
            default                             => $value,
        };
    }

    private function cut(?string $value, int $length): ?string
    {
        return $value === null ? null : mb_substr($value, 0, $length);
    }
}
