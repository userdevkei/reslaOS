<?php

namespace App\Setup\Resources;

use App\Models\Brand;
use App\Support\Crud\CrudResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class BrandResource extends CrudResource
{
    public const TYPES = ['oem' => 'OEM / genuine', 'aftermarket' => 'Aftermarket', 'both' => 'Both'];

    public function key(): string { return 'brands'; }
    public function model(): string { return Brand::class; }
    public function singular(): string { return 'Brand'; }
    public function plural(): string { return 'Brands'; }
    public function group(): string { return 'catalogue_setup'; }
    public function icon(): string { return 'tag'; }
    public function description(): string { return 'Part manufacturers. OEM brands mark genuine parts; aftermarket brands mark equivalents.'; }

    public function fields(?Model $record): array
    {
        return [
            'code'      => ['label' => 'Code', 'required' => true, 'rules' => ['required', ...self::codeRule(), Rule::unique('brands', 'code')->ignore($record?->id)], 'placeholder' => 'BOSCH'],
            'name'      => ['label' => 'Name', 'required' => true, 'rules' => ['required', 'string', 'max:120']],
            'type'      => ['label' => 'Type', 'type' => 'select', 'required' => true, 'default' => 'aftermarket', 'options' => fn () => self::TYPES, 'rules' => ['required', Rule::in(array_keys(self::TYPES))]],
            'country'   => ['label' => 'Country of origin', 'rules' => ['nullable', 'string', 'max:80']],
            'website'   => ['label' => 'Website', 'type' => 'url', 'rules' => ['nullable', 'url', 'max:190'], 'placeholder' => 'https://'],
            'is_active' => ['label' => 'Active', 'type' => 'switch', 'default' => true, 'rules' => ['boolean']],
        ];
    }

    public function columns(): array
    {
        return [
            'code'    => ['label' => 'Code', 'value' => fn ($m) => '<span class="mono strong">' . e($m->code) . '</span>', 'search' => ['code'], 'order' => 'code'],
            'name'    => ['label' => 'Name', 'value' => fn ($m) => e($m->name), 'search' => ['name'], 'order' => 'name'],
            'type'    => ['label' => 'Type', 'value' => fn ($m) => '<span class="badge ' . ($m->type === 'oem' ? 'badge-info' : '') . '">' . e(self::TYPES[$m->type] ?? $m->type) . '</span>', 'order' => 'type'],
            'country' => ['label' => 'Country', 'value' => fn ($m) => e($m->country ?? '—'), 'search' => ['country'], 'order' => 'country'],
            'status'  => ['label' => 'Status', 'value' => fn ($m) => self::activeBadge($m), 'order' => 'is_active'],
        ];
    }
}
