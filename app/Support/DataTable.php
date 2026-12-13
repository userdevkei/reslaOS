<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Server-side processing for DataTables (https://datatables.net/manual/server-side).
 *
 * Column map keys must match <th data-data="…"> in the view:
 *   'name' => [
 *       'search' => ['first_name', 'email'],                          // LIKE on these columns
 *               or fn (Builder $w, string $like, string $term) => $w->orWhere…,
 *       'order'  => 'first_name'  or  fn (Builder $q, string $dir) => $q->orderBy…,
 *   ]
 * Row values are output as HTML: escape user data with e().
 */
class DataTable
{
    private const MAX_LENGTH = 500;

    public static function respond(Request $request, Builder $query, array $columns, Closure $row, ?Closure $defaultOrder = null): JsonResponse
    {
        $total = (clone $query)->count();

        $term = trim((string) $request->input('search.value', ''));
        if ($term !== '') {
            $like = '%' . addcslashes($term, '%_\\') . '%';
            $query->where(function (Builder $where) use ($columns, $like, $term) {
                foreach ($columns as $definition) {
                    $search = $definition['search'] ?? null;
                    if ($search instanceof Closure) {
                        $search($where, $like, $term);
                    } elseif (is_array($search)) {
                        foreach ($search as $column) {
                            $where->orWhere($column, 'like', $like);
                        }
                    }
                }
            });
        }
        $filtered = $term === '' ? $total : (clone $query)->count();

        $ordered = false;
        foreach ((array) $request->input('order', []) as $order) {
            $name  = $request->input('columns.' . (int) ($order['column'] ?? -1) . '.data');
            $dir   = strtolower((string) ($order['dir'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
            $rule  = is_string($name) ? ($columns[$name]['order'] ?? null) : null;

            if ($rule instanceof Closure) {
                $rule($query, $dir);
                $ordered = true;
            } elseif (is_string($rule)) {
                $query->orderBy($rule, $dir);
                $ordered = true;
            }
        }
        if (! $ordered && $defaultOrder) {
            $defaultOrder($query);
        }

        $length = (int) $request->input('length', 25);
        $length = $length < 1 ? self::MAX_LENGTH : min($length, self::MAX_LENGTH);
        $start  = max(0, (int) $request->input('start', 0));

        return response()->json([
            'draw'            => (int) $request->input('draw', 0),
            'recordsTotal'    => $total,
            'recordsFiltered' => $filtered,
            'data'            => $query->skip($start)->take($length)->get()->map($row)->values(),
        ]);
    }
}
