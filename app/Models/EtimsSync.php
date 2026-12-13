<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;

class EtimsSync extends Model
{
    use HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array { return ['synced_at' => 'datetime']; }

    public static function for(string $environment, string $kind): self
    {
        return static::firstOrCreate(['environment' => $environment, 'kind' => $kind]);
    }
}
