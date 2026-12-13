<?php

namespace App\Setup\Resources;

use App\Models\Bin;
use App\Models\Warehouse;
use App\Support\Crud\CrudResource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class BinResource extends CrudResource
{
    public function key(): string { return 'bins'; }
    public function model(): string { return Bin::class; }
    public function singular(): string { return 'Bin'; }
    public function plural(): string { return 'Bins'; }
    public function group(): string { return 'locations'; }
    public function icon(): string { return 'archive'; }
    public function description(): string { return 'Shelf positions inside warehouses that track stock by bin.'; }

    public function query(): Builder
    {
        return Bin::query()->with('warehouse:id,code,name');
    }

    public function fields(?Model $record): array
    {
        return [
            'warehouse_id' => ['label' => 'Warehouse', 'type' => 'select', 'required' => true, 'rules' => ['required', Rule::exists('warehouses', 'id')],
                               'options' => fn () => Warehouse::query()->where(fn ($q) => $q->where('is_active', true)->where('uses_bins', true))->orWhere('id', $record?->warehouse_id)
                                   ->orderBy('code')->get()->mapWithKeys(fn ($w) => [$w->id => "{$w->code} — {$w->name}"])->all(),
                               'hint' => 'Only warehouses with "Track stock by bin" switched on are listed.'],
            'code'         => ['label' => 'Bin code', 'required' => true, 'placeholder' => 'A-01-03', 'hint' => 'Unique within the warehouse, e.g. aisle-rack-shelf.',
                               'rules' => ['required', 'regex:/^[A-Za-z0-9][A-Za-z0-9\-_.\/]{0,29}$/', function ($a, $v, $fail) use ($record) {
                                   if (Bin::where('warehouse_id', request('warehouse_id'))->where('code', strtoupper(trim($v)))->when($record, fn ($q) => $q->whereKeyNot($record->id))->exists()) {
                                       $fail('This bin code already exists in that warehouse.');
                                   }
                               }]],
            'zone'         => ['label' => 'Zone', 'rules' => ['nullable', 'string', 'max:40'], 'placeholder' => 'Fast movers'],
            'description'  => ['label' => 'Description', 'rules' => ['nullable', 'string', 'max:150']],
            'is_active'    => ['label' => 'Active', 'type' => 'switch', 'default' => true, 'rules' => ['boolean']],
        ];
    }

    public function columns(): array
    {
        return [
            'code'      => ['label' => 'Bin', 'value' => fn ($m) => '<span class="mono strong">' . e($m->code) . '</span>', 'search' => ['code'], 'order' => 'code'],
            'warehouse' => ['label' => 'Warehouse', 'value' => fn ($m) => e($m->warehouse ? "{$m->warehouse->code} — {$m->warehouse->name}" : '—'),
                            'search' => fn ($w, $like) => $w->orWhereHas('warehouse', fn ($q) => $q->where('code', 'like', $like)->orWhere('name', 'like', $like))],
            'zone'      => ['label' => 'Zone', 'value' => fn ($m) => e($m->zone ?? '—'), 'search' => ['zone'], 'order' => 'zone'],
            'desc'      => ['label' => 'Description', 'value' => fn ($m) => e($m->description ?? ''), 'search' => ['description']],
            'status'    => ['label' => 'Status', 'value' => fn ($m) => self::activeBadge($m), 'order' => 'is_active'],
        ];
    }

    public function filters(): array
    {
        return [
            'warehouse' => [
                'label'   => 'Warehouse',
                'options' => fn () => Warehouse::where('uses_bins', true)->orderBy('code')->get()->mapWithKeys(fn ($w) => [$w->id => "{$w->code} — {$w->name}"])->all(),
                'apply'   => fn (Builder $q, $v) => $q->where('warehouse_id', $v),
            ],
        ];
    }

    public function defaultOrder(Builder $query): void
    {
        $query->orderBy('warehouse_id')->orderBy('code');
    }
}
