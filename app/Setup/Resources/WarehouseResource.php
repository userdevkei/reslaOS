<?php

namespace App\Setup\Resources;

use App\Models\Branch;
use App\Models\Warehouse;
use App\Support\Crud\CrudResource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class WarehouseResource extends CrudResource
{
    public const TYPES = [
        'main'        => 'Main store',
        'workshop'    => 'Workshop store',
        'showroom'    => 'Showroom / counter',
        'quarantine'  => 'Quarantine / inspection',
        'transit'     => 'In transit (virtual)',
        'consignment' => 'Consignment',
    ];

    public function key(): string { return 'warehouses'; }
    public function model(): string { return Warehouse::class; }
    public function singular(): string { return 'Warehouse'; }
    public function plural(): string { return 'Warehouses'; }
    public function group(): string { return 'locations'; }
    public function icon(): string { return 'box'; }
    public function description(): string { return 'Stock-holding locations within a branch. Stock balances and movements are per warehouse.'; }

    public function query(): Builder
    {
        return Warehouse::query()->with('branch:id,code,name')->withCount('bins');
    }

    public function fields(?Model $record): array
    {
        return [
            'branch_id' => ['label' => 'Branch', 'type' => 'select', 'required' => true, 'rules' => ['required', Rule::exists('branches', 'id')],
                            'options' => fn () => Branch::query()->where('is_active', true)->orWhere('id', $record?->branch_id)->orderBy('name')->get()->mapWithKeys(fn ($b) => [$b->id => "{$b->code} — {$b->name}"])->all()],
            'code'      => ['label' => 'Code', 'required' => true, 'rules' => ['required', ...self::codeRule(), Rule::unique('warehouses', 'code')->ignore($record?->id)], 'placeholder' => 'NBI-MAIN', 'hint' => 'Unique across all branches.'],
            'name'      => ['label' => 'Name', 'required' => true, 'rules' => ['required', 'string', 'max:120'], 'placeholder' => 'Nairobi main store'],
            'type'      => ['label' => 'Type', 'type' => 'select', 'required' => true, 'options' => fn () => self::TYPES, 'default' => 'main', 'rules' => ['required', Rule::in(array_keys(self::TYPES))],
                            'hint' => 'Quarantine holds returned/suspect stock; transit is used for inter-branch transfers.'],
            'uses_bins' => ['label' => 'Track stock by bin', 'type' => 'switch', 'rules' => ['boolean'], 'hint' => 'Every receipt/issue must name a bin.'],
            'notes'     => ['label' => 'Notes', 'rules' => ['nullable', 'string', 'max:255'], 'full' => true],
            'is_active' => ['label' => 'Active', 'type' => 'switch', 'default' => true, 'rules' => ['boolean']],
        ];
    }

    public function columns(): array
    {
        return [
            'code'   => ['label' => 'Code', 'value' => fn ($m) => '<span class="mono strong">' . e($m->code) . '</span>', 'search' => ['code'], 'order' => 'code'],
            'name'   => ['label' => 'Name', 'value' => fn ($m) => self::strong($m->name), 'search' => ['name'], 'order' => 'name'],
            'branch' => ['label' => 'Branch', 'value' => fn ($m) => e($m->branch ? "{$m->branch->code} — {$m->branch->name}" : '—'),
                         'search' => fn ($w, $like) => $w->orWhereHas('branch', fn ($b) => $b->where('name', 'like', $like)->orWhere('code', 'like', $like))],
            'type'   => ['label' => 'Type', 'value' => fn ($m) => e(self::TYPES[$m->type] ?? $m->type), 'order' => 'type'],
            'bins'   => ['label' => 'Bins', 'value' => fn ($m) => $m->uses_bins ? e($m->bins_count) : '<span class="muted">Not used</span>', 'order' => 'bins_count', 'class' => 'text-end'],
            'status' => ['label' => 'Status', 'value' => fn ($m) => self::activeBadge($m), 'order' => 'is_active'],
        ];
    }

    public function filters(): array
    {
        return [
            'branch' => [
                'label'   => 'Branch',
                'options' => fn () => Branch::orderBy('name')->pluck('name', 'id')->all(),
                'apply'   => fn (Builder $q, $v) => $q->where('branch_id', $v),
            ],
        ];
    }

    public function defaultOrder(Builder $query): void
    {
        $query->orderBy('code');
    }

    public function deleteBlocker(Model $record): ?string
    {
        $count = $record->bins()->count();

        return $count ? "Warehouse {$record->code} has {$count} bin(s)." : null;
    }
}
