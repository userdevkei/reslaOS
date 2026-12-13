<?php

namespace App\Models\Central;

use Illuminate\Database\Eloquent\Model;

class TenantEvent extends Model
{
    protected $connection = 'central';

    protected $guarded = ['id'];

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['data' => 'array', 'created_at' => 'datetime'];
    }
}
