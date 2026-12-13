<?php

namespace App\Setup\Resources;

use App\Models\Unit;
use App\Models\UnitConversion;
use App\Support\Crud\CrudResource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/** Generic conversions (1 BOX = 10 PCS). Product-specific pack sizes come with M003 Products. */
class UnitConversionResource extends CrudResource
{
    public function key(): string { return 'unit-conversions'; }
    public function model(): string { return UnitConversion::class; }
    public function singular(): string { return 'Unit conversion'; }
    public function plural(): string { return 'Unit conversions'; }
    public function group(): string { return 'catalogue_setup'; }
    public function icon(): string { return 'repeat'; }
    public function description(): string { return 'Standard conversions between units, e.g. 1 DOZEN = 12 PCS. The reverse is calculated automatically.'; }
    public function hasActiveFlag(): bool { return false; }

    public function query(): Builder
    {
        return UnitConversion::query()->with('fromUnit:id,code,name', 'toUnit:id,code,name');
    }

    public function fields(?Model $record): array
    {
        $units = fn () => Unit::query()->where('is_active', true)->orderBy('code')->get()->mapWithKeys(fn ($u) => [$u->id => "{$u->code} — {$u->name}"])->all();

        return [
            'from_unit_id' => ['label' => 'From (1 ×)', 'type' => 'select', 'required' => true, 'options' => $units, 'rules' => ['required', Rule::exists('units', 'id')]],
            'factor'       => ['label' => 'Equals', 'type' => 'decimal', 'required' => true, 'rules' => ['required', 'numeric', 'gt:0', 'max:999999999'], 'placeholder' => '10'],
            'to_unit_id'   => ['label' => 'To unit', 'type' => 'select', 'required' => true, 'options' => $units,
                               'rules' => ['required', Rule::exists('units', 'id'), 'different:from_unit_id', function ($a, $v, $fail) use ($record) {
                                   $clash = UnitConversion::query()
                                       ->where(fn ($q) => $q->where(['from_unit_id' => request('from_unit_id'), 'to_unit_id' => $v])
                                           ->orWhere(fn ($q) => $q->where(['from_unit_id' => $v, 'to_unit_id' => request('from_unit_id')])))
                                       ->when($record, fn ($q) => $q->whereKeyNot($record->id))
                                       ->exists();
                                   if ($clash) {
                                       $fail('A conversion between these two units already exists (in one direction or the other).');
                                   }
                               }]],
        ];
    }

    public function columns(): array
    {
        return [
            'conversion' => ['label' => 'Conversion', 'value' => fn ($m) => '<span class="strong">' . e($m->getAuditLabel()) . '</span>',
                             'search' => fn ($w, $like) => $w->orWhereHas('fromUnit', fn ($q) => $q->where('code', 'like', $like))->orWhereHas('toUnit', fn ($q) => $q->where('code', 'like', $like))],
            'reverse'    => ['label' => 'Reverse', 'value' => fn ($m) => e('1 ' . $m->toUnit?->code . ' = ' . rtrim(rtrim(number_format(1 / (float) $m->factor, 6, '.', ''), '0'), '.') . ' ' . $m->fromUnit?->code)],
        ];
    }

    public function defaultOrder(Builder $query): void
    {
        $query->orderBy('from_unit_id');
    }
}
