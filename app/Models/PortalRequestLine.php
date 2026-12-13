<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;

class PortalRequestLine extends Model
{
    use HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array { return ['quantity' => 'decimal:2']; }
}
