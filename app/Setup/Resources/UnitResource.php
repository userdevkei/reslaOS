<?php

namespace App\Setup\Resources;

use App\Models\Category;
use App\Models\Unit;
use App\Models\UnitConversion;
use App\Support\Crud\CrudResource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class UnitResource extends CrudResource
{
    public function key(): string { return 'units'; }
    public function model(): string { return Unit::class; }
    public function singular(): string { return 'Unit of measure'; }
    public function plural(): string { return 'Units of measure'; }
    public function group(): string { return 'catalogue_setup'; }
    public function icon(): string { return 'ruler'; }
    public function description(): string { return 'How quantities are counted: pieces, sets, litres, boxes.'; }

    public function fields(?Model $record): array
    {
        return [
            'code'      => ['label' => 'Code', 'required' => true, 'rules' => ['required', ...self::codeRule(), Rule::unique('units', 'code')->ignore($record?->id)], 'placeholder' => 'PCS'],
            'name'      => ['label' => 'Name', 'required' => true, 'rules' => ['required', 'string', 'max:80'], 'placeholder' => 'Piece'],
            'decimals'  => ['label' => 'Decimal places allowed', 'type' => 'select', 'default' => 0, 'rules' => ['required', 'integer', 'between:0,4'],
                            'options' => fn () => [0 => '0 — whole units only', 1 => '1', 2 => '2 (e.g. litres)', 3 => '3', 4 => '4'],
                            'hint' => 'Quantities in this unit are rounded/validated to this precision.'],
            'is_active' => ['label' => 'Active', 'type' => 'switch', 'default' => true, 'rules' => ['boolean']],
        ];
    }

    public function columns(): array
    {
        return [
            'code'     => ['label' => 'Code', 'value' => fn ($m) => '<span class="mono strong">' . e($m->code) . '</span>', 'search' => ['code'], 'order' => 'code'],
            'name'     => ['label' => 'Name', 'value' => fn ($m) => e($m->name), 'search' => ['name'], 'order' => 'name'],
            'decimals' => ['label' => 'Decimals', 'value' => fn ($m) => e($m->decimals), 'order' => 'decimals', 'class' => 'text-end'],
            'status'   => ['label' => 'Status', 'value' => fn ($m) => self::activeBadge($m), 'order' => 'is_active'],
        ];
    }

    public function defaultOrder(Builder $query): void
    {
        $query->orderBy('code');
    }

    public function deleteBlocker(Model $record): ?string
    {
        if (UnitConversion::where('from_unit_id', $record->id)->orWhere('to_unit_id', $record->id)->exists()) {
            return "Unit {$record->code} is used in conversions.";
        }

        return Category::where('default_unit_id', $record->id)->exists() ? "Unit {$record->code} is a category default." : null;
    }
}
