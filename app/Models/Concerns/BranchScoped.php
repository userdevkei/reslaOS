<?php

namespace App\Models\Concerns;

use App\Support\Scope\BranchScope;

/** Branch-owned record (BR22). See App\Support\Scope\BranchContext. */
trait BranchScoped
{
    public static function bootBranchScoped(): void
    {
        static::addGlobalScope(new BranchScope());
    }
}
