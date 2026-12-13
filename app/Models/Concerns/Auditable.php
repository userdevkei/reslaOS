<?php

namespace App\Models\Concerns;

use App\Models\AuditLog;
use App\Services\Audit\Auditor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Add to any model to log created/updated/deleted/restored with before/after values.
 *
 * Optional properties on the model:
 *   protected array $auditExclude = ['last_seen_at'];   // never logged, changes to only these are ignored
 *   protected array $auditRedact  = ['bank_account'];   // logged as "[redacted]" (shows that it changed)
 *   public function getAuditMeta(): array { return ['product_id' => $this->product_id]; }  // extra context (parent links)
 *
 * Not captured: query-builder mass updates/deletes (Model::where()->update()) — they fire no model events.
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(fn (Model $model) => app(Auditor::class)->modelEvent('created', $model));
        static::updated(fn (Model $model) => app(Auditor::class)->modelEvent('updated', $model));
        static::deleted(fn (Model $model) => app(Auditor::class)->modelEvent('deleted', $model));

        if (method_exists(static::class, 'restored')) {
            static::restored(fn (Model $model) => app(Auditor::class)->modelEvent('restored', $model));
        }
    }

    public function getAuditExclude(): array
    {
        return property_exists($this, 'auditExclude') ? $this->auditExclude : [];
    }

    public function getAuditRedact(): array
    {
        return property_exists($this, 'auditRedact') ? $this->auditRedact : [];
    }

    /** Snapshot label stored with each entry (override in the model for something better). */
    public function getAuditLabel(): string
    {
        foreach (['name', 'title', 'label', 'number', 'reference', 'code'] as $attribute) {
            $known = array_key_exists($attribute, $this->getAttributes())
                || $this->hasGetMutator($attribute)
                || $this->hasAttributeMutator($attribute);

            if ($known && is_string($value = $this->getAttribute($attribute)) && $value !== '') {
                return $value;
            }
        }

        return (string) $this->getKey();
    }

    public function audits(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'subject_id', $this->getKeyName())
            ->where('subject_type', $this->getMorphClass())
            ->orderByDesc('seq');
    }
}
