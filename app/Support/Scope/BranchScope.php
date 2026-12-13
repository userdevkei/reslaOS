<?php

namespace App\Support\Scope;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/** Records with no branch are company-wide and visible to everyone with the module permission. */
class BranchScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $ids = app(BranchContext::class)->visibleBranchIds();
        if ($ids === null) {
            return;
        }
        $col = $model->qualifyColumn($model->branchScopeColumn ?? 'branch_id');
        $builder->where(fn ($q) => $q->whereNull($col)->when($ids, fn ($w) => $w->orWhereIn($col, $ids)));
    }
}
