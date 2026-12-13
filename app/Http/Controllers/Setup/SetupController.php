<?php

namespace App\Http\Controllers\Setup;

use App\Http\Controllers\Controller;
use App\Support\Crud\CrudResource;
use App\Support\Crud\ResourceRegistry;
use App\Support\DataTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** One controller for every setup table defined in config/setup.php. */
class SetupController extends Controller
{
    public function __construct(private ResourceRegistry $registry) {}

    public function hub(): View
    {
        $sections = collect($this->registry->sections())->map(function (array $section) {
            $section['resources'] = array_values(array_filter($section['resources'], fn (CrudResource $r) => Gate::allows($r->permission('view'))));
            return $section;
        })->filter(fn ($s) => $s['resources'] !== [])->all();

        abort_if($sections === [], 403);

        return view('setup.hub', ['sections' => $sections]);
    }

    public function index(string $resource): View
    {
        $r = $this->resource($resource, 'view');

        return view('setup.index', ['resource' => $r, 'siblings' => $this->visibleSiblings($r)]);
    }

    public function data(Request $request, string $resource): JsonResponse
    {
        $r     = $this->resource($resource, 'view');
        $query = $r->query();

        if ($r->hasActiveFlag()) {
            match ($request->input('status', 'active')) {
                'inactive' => $query->where('is_active', false),
                'all'      => null,
                default    => $query->where('is_active', true),
            };
        }
        foreach ($r->filters() as $name => $filter) {
            if (filled($value = $request->input($name))) {
                ($filter['apply'])($query, $value);
            }
        }

        $columns = $r->columns();
        $canEdit = Gate::allows($r->permission('manage'));

        return DataTable::respond(
            $request,
            $query,
            collect($columns)->map(fn ($c) => array_intersect_key($c, array_flip(['search', 'order'])))->all(),
            fn (Model $m) => collect($columns)->map(fn ($c) => ($c['value'])($m))->all()
                + ['actions' => view('setup.partials.actions', ['resource' => $r, 'record' => $m, 'canEdit' => $canEdit])->render()],
            fn (Builder $q) => $r->defaultOrder($q),
        );
    }

    public function create(string $resource): View
    {
        $r = $this->resource($resource, 'manage');

        return $this->form($r, new ($r->model()));
    }

    public function store(Request $request, string $resource): RedirectResponse
    {
        $r      = $this->resource($resource, 'manage');
        $record = new ($r->model());

        $this->save($request, $r, $record);

        return $request->boolean('add_another')
            ? redirect()->route('setup.create', $r->key())->with('status', $r->singular() . ' saved. Add the next one.')
            : redirect()->route('setup.index', $r->key())->with('status', $r->singular() . ' "' . $r->label($record) . '" created.');
    }

    public function edit(string $resource, string $id): View
    {
        $r = $this->resource($resource, 'view');

        return $this->form($r, $r->query()->findOrFail($id));
    }

    public function update(Request $request, string $resource, string $id): RedirectResponse
    {
        $r      = $this->resource($resource, 'manage');
        $record = $r->query()->findOrFail($id);

        $this->save($request, $r, $record);

        return redirect()->route('setup.edit', [$r->key(), $record->getKey()])->with('status', $r->singular() . ' saved.');
    }

    public function destroy(string $resource, string $id): RedirectResponse
    {
        $r      = $this->resource($resource, 'manage');
        $record = $r->query()->findOrFail($id);

        if ($reason = $r->deleteBlocker($record)) {
            return back()->with('error', $reason . ($r->hasActiveFlag() ? ' Deactivate it instead.' : ''));
        }

        try {
            $record->delete();
        } catch (QueryException) {
            // A foreign key still points here (data added by a module this resource doesn't know about).
            return back()->with('error', $r->singular() . ' "' . $r->label($record) . '" is in use and cannot be deleted.' . ($r->hasActiveFlag() ? ' Deactivate it instead.' : ''));
        }

        return redirect()->route('setup.index', $r->key())->with('status', $r->singular() . ' "' . $r->label($record) . '" deleted.');
    }

    /* ------------------------------------------------------------------ */

    private function resource(string $key, string $ability): CrudResource
    {
        $r = $this->registry->get($key);
        Gate::authorize($r->permission($ability));

        return $r;
    }

    private function form(CrudResource $r, Model $record): View
    {
        return view('setup.form', [
            'resource' => $r,
            'record'   => $record,
            'fields'   => $r->fields($record->exists ? $record : null),
            'siblings' => $this->visibleSiblings($r),
            'canEdit'  => Gate::allows($r->permission('manage')),
        ]);
    }

    private function save(Request $request, CrudResource $r, Model $record): void
    {
        $fields = $r->fields($record->exists ? $record : null);

        $rules = [];
        foreach ($fields as $name => $field) {
            $rules[$name] = $field['rules'] ?? ['nullable'];
            if (isset($field['each'])) {
                $rules[$name . '.*'] = $field['each'];    // multiselect items
            }
        }

        $data = $request->validate($rules, [], collect($fields)->map(fn ($f) => $f['label'])->all());

        foreach ($fields as $name => $field) {
            match ($field['type'] ?? 'text') {
                'switch'      => $data[$name] = $request->boolean($name),
                'multiselect' => $data[$name] = array_values(array_filter((array) ($data[$name] ?? []))),
                default       => null,
            };
        }

        DB::transaction(function () use ($r, $record, $data) {
            $created = ! $record->exists;
            $record->forceFill($r->prepare($data, $record->exists ? $record : null))->save();
            $r->afterSave($record, $created);
        });
    }

    private function visibleSiblings(CrudResource $r): array
    {
        return array_values(array_filter($this->registry->siblings($r), fn (CrudResource $s) => Gate::allows($s->permission('view'))));
    }
}
