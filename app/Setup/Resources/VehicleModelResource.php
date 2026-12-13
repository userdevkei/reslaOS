<?php

namespace App\Setup\Resources;

use App\Models\VehicleMake;
use App\Models\VehicleModel;
use App\Support\Crud\CrudResource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class VehicleModelResource extends CrudResource
{
    public const SEGMENTS = [
        'pickup'       => 'Pickup',
        'suv'          => 'SUV',
        'light_truck'  => 'Light truck',
        'medium_truck' => 'Medium truck',
        'heavy_truck'  => 'Heavy truck / prime mover',
        'bus'          => 'Bus',
        'other'        => 'Other',
    ];

    public function key(): string { return 'vehicle-models'; }
    public function model(): string { return VehicleModel::class; }
    public function singular(): string { return 'Vehicle model'; }
    public function plural(): string { return 'Vehicle models'; }
    public function group(): string { return 'catalogue_setup'; }
    public function icon(): string { return 'truck'; }
    public function description(): string { return 'Models and engine codes used for fitment ("fits NQR, 4HK1, 2008–2015").'; }

    public function query(): Builder
    {
        return VehicleModel::query()->with('make:id,name');
    }

    public function fields(?Model $record): array
    {
        $year = (int) now()->format('Y') + 1;

        return [
            'make_id'      => ['label' => 'Make', 'type' => 'select', 'required' => true, 'rules' => ['required', Rule::exists('vehicle_makes', 'id')],
                               'options' => fn () => VehicleMake::where('is_active', true)->orWhere('id', $record?->make_id)->orderBy('name')->pluck('name', 'id')->all()],
            'name'         => ['label' => 'Model', 'required' => true, 'placeholder' => 'NQR', 'rules' => ['required', 'string', 'max:80', function ($a, $v, $fail) use ($record) {
                                   if (VehicleModel::where('make_id', request('make_id'))->where('name', trim($v))->when($record, fn ($q) => $q->whereKeyNot($record->id))->exists()) {
                                       $fail('This model already exists for that make.');
                                   }
                               }]],
            'segment'      => ['label' => 'Segment', 'type' => 'select', 'required' => true, 'default' => 'light_truck', 'options' => fn () => self::SEGMENTS, 'rules' => ['required', Rule::in(array_keys(self::SEGMENTS))]],
            'year_from'    => ['label' => 'From year', 'type' => 'number', 'rules' => ['nullable', 'integer', "between:1950,{$year}"]],
            'year_to'      => ['label' => 'To year', 'type' => 'number', 'rules' => ['nullable', 'integer', "between:1950,{$year}", 'gte:year_from'], 'hint' => 'Leave blank if still in production.'],
            'engine_codes' => ['label' => 'Engine codes', 'rules' => ['nullable', 'string', 'max:190'], 'placeholder' => '4HK1, 4HK1-TCN', 'hint' => 'Comma-separated.'],
            'is_active'    => ['label' => 'Active', 'type' => 'switch', 'default' => true, 'rules' => ['boolean']],
        ];
    }

    public function columns(): array
    {
        return [
            'make'    => ['label' => 'Make', 'value' => fn ($m) => e($m->make?->name ?? '—'),
                          'search' => fn ($w, $like) => $w->orWhereHas('make', fn ($q) => $q->where('name', 'like', $like))],
            'name'    => ['label' => 'Model', 'value' => fn ($m) => '<span class="strong">' . e($m->name) . '</span>', 'search' => ['name'], 'order' => 'name'],
            'segment' => ['label' => 'Segment', 'value' => fn ($m) => e(self::SEGMENTS[$m->segment] ?? $m->segment), 'order' => 'segment'],
            'years'   => ['label' => 'Years', 'value' => fn ($m) => e(($m->year_from ?? '…') . ' – ' . ($m->year_to ?? 'present')), 'order' => 'year_from'],
            'engines' => ['label' => 'Engines', 'value' => fn ($m) => '<span class="mono">' . e($m->engine_codes ?? '—') . '</span>', 'search' => ['engine_codes']],
            'status'  => ['label' => 'Status', 'value' => fn ($m) => self::activeBadge($m), 'order' => 'is_active'],
        ];
    }

    public function filters(): array
    {
        return [
            'make'    => ['label' => 'Make', 'options' => fn () => VehicleMake::orderBy('name')->pluck('name', 'id')->all(), 'apply' => fn (Builder $q, $v) => $q->where('make_id', $v)],
            'segment' => ['label' => 'Segment', 'options' => fn () => self::SEGMENTS, 'apply' => fn (Builder $q, $v) => $q->where('segment', $v)],
        ];
    }

    public function prepare(array $data, ?Model $record): array
    {
        $data['name'] = trim($data['name']);
        if (! empty($data['engine_codes'])) {
            $data['engine_codes'] = collect(explode(',', $data['engine_codes']))->map(fn ($c) => strtoupper(trim($c)))->filter()->unique()->implode(', ');
        }

        return $data;
    }
}
