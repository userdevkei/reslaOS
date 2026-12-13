<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;

class RolePermission extends Model
{
    use HasStringId;

    protected $table = 'role_permissions';

    protected $fillable = ['role_id', 'permission_id', 'scope', 'limit_amount', 'limit_currency'];
}
