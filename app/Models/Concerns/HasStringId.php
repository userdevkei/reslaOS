<?php

namespace App\Models\Concerns;

use App\Services\Common;
use RuntimeException;

trait HasStringId
{
    public static function bootHasStringId(): void
    {
        static::creating(function ($model) {
            $key = $model->getKeyName();
            if (empty($model->{$key})) {
                $model->{$key} = static::generateStringId();
            }
        });
    }

    /** Also use this for query-builder bulk inserts that bypass Eloquent events. */
    public static function generateStringId(): string
    {
        $common   = app(Common::class);
        $instance = new static;

        for ($i = 0; $i < 10; $i++) {
            $id = $common->IDGenerator();
            if (strlen($id) === 12 && ! $instance->newQueryWithoutScopes()->whereKey($id)->exists()) {
                return $id;
            }
        }

        throw new RuntimeException('Unable to generate a unique ID for ' . static::class);
    }

    public function getIncrementing(): bool
    {
        return false;
    }

    public function getKeyType(): string
    {
        return 'string';
    }
}
