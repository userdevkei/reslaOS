<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;

class EtimsSubmission extends Model
{
    use HasStringId;

    protected $guarded = ['id'];
    public const UPDATED_AT = null;

    protected function casts(): array { return ['request' => 'array', 'response' => 'array', 'created_at' => 'datetime']; }
}
