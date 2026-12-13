<?php

namespace App\Setup\Resources;

use App\Models\VehicleMake;
use App\Support\Crud\CrudResource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class VehicleMakeResource extends CrudResource
{
    public function key(): string { return 'vehicle-makes'; }
    public function model(): string { return VehicleMake::class; }
    public function singular(): string { return 'Vehicle make'; }
    public function plural(): string { return 'Vehicle makes'; }
    public function group(): string { return 'catalogue_setup'; }
    public function icon(): string { return 'truck'; }
    public function description(): string { return 'Vehicle manufacturers used for part fitment and fleet records.'; }

    public function query(): Builder
    {
        return VehicleMake::query()->withCount('models');
    }

    public function fields(?Model $record): array
    {
        return [
            'code'      => ['label' => 'Code', 'required' => true, 'rules' => ['required', ...self::codeRule(), Rule::unique('vehicle_makes', 'code')->ignore($record?->id)], 'placeholder' => 'ISUZU'],
            'name'      => ['label' => 'Name', 'required' => true, 'rules' => ['required', 'string', 'max:80']],
            'is_active' => ['label' => 'Active', 'type' => 'switch', 'default' => true, 'rules' => ['boolean']],
        ];
    }

    public function columns(): array
    {
        return [
            'code'   => ['label' => 'Code', 'value' => fn ($m) => '<span class="mono strong">' . e($m->code) . '</span>', 'search' => ['code'], 'order' => 'code'],
            'name'   => ['label' => 'Name', 'value' => fn ($m) => e($m->name), 'search' => ['name'], 'order' => 'name'],
            'models' => ['label' => 'Models', 'value' => fn ($m) => '<a href="' . e(route('setup.index', ['vehicle-models', 'make' => $m->id])) . '">' . e($m->models_count) . '</a>', 'order' => 'models_count', 'class' => 'text-end'],
            'status' => ['label' => 'Status', 'value' => fn ($m) => self::activeBadge($m), 'order' => 'is_active'],
        ];
    }

    public function deleteBlocker(Model $record): ?string
    {
        $count = $record->models()->count();

        return $count ? "{$record->name} has {$count} model(s)." : null;
    }
}
