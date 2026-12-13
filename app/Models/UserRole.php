<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;

class UserRole extends Model
{
    use HasStringId;

    protected $table = 'user_roles';

    protected $fillable = ['user_id', 'role_id', 'branch_id', 'expires_at', 'granted_by'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }
}
