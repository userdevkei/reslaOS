<?php

namespace App\Setup\Resources;

use App\Models\Branch;
use App\Models\User;
use App\Support\Crud\CrudResource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class BranchResource extends CrudResource
{
    public const TYPES = ['head_office' => 'Head office', 'branch' => 'Branch', 'depot' => 'Depot', 'service_centre' => 'Service centre'];

    public function key(): string { return 'branches'; }
    public function model(): string { return Branch::class; }
    public function singular(): string { return 'Branch'; }
    public function plural(): string { return 'Branches'; }
    public function group(): string { return 'locations'; }
    public function icon(): string { return 'building'; }
    public function description(): string { return 'Physical sites. Users, warehouses, sales and stock are scoped to branches.'; }

    public function query(): Builder
    {
        return Branch::query()->with('manager:id,first_name,last_name')->withCount('warehouses');
    }

    public function fields(?Model $record): array
    {
        return [
            'code'      => ['label' => 'Code', 'required' => true, 'rules' => ['required', ...self::codeRule(), Rule::unique('branches', 'code')->ignore($record?->id)], 'placeholder' => 'NBI', 'hint' => 'Short unique code used on documents, e.g. NBI, MSA.'],
            'name'      => ['label' => 'Name', 'required' => true, 'rules' => ['required', 'string', 'max:120'], 'placeholder' => 'Nairobi — Industrial Area'],
            'type'      => ['label' => 'Type', 'type' => 'select', 'required' => true, 'options' => fn () => self::TYPES, 'default' => 'branch',
                            'rules' => ['required', Rule::in(array_keys(self::TYPES)), function ($a, $v, $fail) use ($record) {
                                if ($v === 'head_office' && Branch::where('type', 'head_office')->when($record, fn ($q) => $q->whereKeyNot($record->id))->exists()) {
                                    $fail('There is already a head office.');
                                }
                            }]],
            'manager_id' => ['label' => 'Branch manager', 'type' => 'select', 'empty' => 'None', 'rules' => ['nullable', Rule::exists('users', 'id')->whereNull('deleted_at')],
                            'options' => fn () => User::query()->where('is_active', true)->orderBy('first_name')->get()->mapWithKeys(fn ($u) => [$u->id => $u->name])->all()],
            'phone'     => ['label' => 'Phone', 'type' => 'tel', 'rules' => ['nullable', 'regex:/^\+?[0-9 ]{7,20}$/']],
            'email'     => ['label' => 'Email', 'type' => 'email', 'rules' => ['nullable', 'email', 'max:150']],
            'address'   => ['label' => 'Address', 'rules' => ['nullable', 'string', 'max:255'], 'full' => true],
            'city'      => ['label' => 'City / town', 'rules' => ['nullable', 'string', 'max:80']],
            'latitude'  => ['label' => 'Latitude', 'type' => 'decimal', 'rules' => ['nullable', 'numeric', 'between:-90,90'], 'hint' => 'For maps and delivery routing (M033).'],
            'longitude' => ['label' => 'Longitude', 'type' => 'decimal', 'rules' => ['nullable', 'numeric', 'between:-180,180']],
            'is_active' => ['label' => 'Active', 'type' => 'switch', 'default' => true, 'rules' => ['boolean']],
        ];
    }

    public function columns(): array
    {
        return [
            'code'       => ['label' => 'Code', 'value' => fn ($m) => '<span class="mono strong">' . e($m->code) . '</span>', 'search' => ['code'], 'order' => 'code'],
            'name'       => ['label' => 'Name', 'value' => fn ($m) => self::strong($m->name, $m->city), 'search' => ['name', 'city'], 'order' => 'name'],
            'type'       => ['label' => 'Type', 'value' => fn ($m) => e(self::TYPES[$m->type] ?? $m->type), 'order' => 'type'],
            'manager'    => ['label' => 'Manager', 'value' => fn ($m) => e($m->manager?->name ?? '—')],
            'warehouses' => ['label' => 'Warehouses', 'value' => fn ($m) => e($m->warehouses_count), 'order' => 'warehouses_count', 'class' => 'text-end'],
            'status'     => ['label' => 'Status', 'value' => fn ($m) => self::activeBadge($m), 'order' => 'is_active'],
        ];
    }

    public function defaultOrder(Builder $query): void
    {
        $query->orderByRaw("type = 'head_office' desc")->orderBy('name');
    }

    public function deleteBlocker(Model $record): ?string
    {
        $count = $record->warehouses()->count();

        return $count ? "Branch {$record->code} has {$count} warehouse(s)." : null;
    }
}
