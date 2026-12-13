<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;

class Permission extends Model
{
    use HasStringId;

    protected $fillable = ['key', 'group', 'label', 'supports_limit', 'deprecated'];

    protected function casts(): array
    {
        return ['supports_limit' => 'boolean', 'deprecated' => 'boolean'];
    }
}
