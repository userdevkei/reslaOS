<?php

namespace App\Setup\Resources;

use App\Models\Category;
use App\Models\TaxClass;
use App\Models\Unit;
use App\Support\Crud\CrudResource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class CategoryResource extends CrudResource
{
    public function key(): string { return 'categories'; }
    public function model(): string { return Category::class; }
    public function singular(): string { return 'Category'; }
    public function plural(): string { return 'Categories'; }
    public function group(): string { return 'catalogue_setup'; }
    public function icon(): string { return 'layers'; }
    public function description(): string { return 'Product category tree (up to ' . Category::MAX_DEPTH . ' levels). Defaults for unit and tax are applied to new products.'; }

    public function query(): Builder
    {
        return Category::query()->with('defaultUnit:id,code', 'defaultTaxClass:id,code')->withCount('children');
    }

    public function fields(?Model $record): array
    {
        $blocked = $record ? array_merge([$record->id], $record->descendantIds()) : [];

        return [
            'parent_id'  => ['label' => 'Parent category', 'type' => 'select', 'empty' => '— Top level —',
                             'options' => fn () => Category::query()->whereNotIn('id', $blocked)->where('depth', '<', Category::MAX_DEPTH - 1)->orderBy('path')->pluck('path', 'id')->all(),
                             'rules' => ['nullable', Rule::exists('categories', 'id'), Rule::notIn($blocked)]],
            'code'       => ['label' => 'Code', 'required' => true, 'rules' => ['required', ...self::codeRule(), Rule::unique('categories', 'code')->ignore($record?->id)], 'placeholder' => 'FLT-OIL'],
            'name'       => ['label' => 'Name', 'required' => true, 'rules' => ['required', 'string', 'max:120'], 'placeholder' => 'Oil filters'],
            'default_unit_id'      => ['label' => 'Default unit', 'type' => 'select', 'empty' => 'None', 'rules' => ['nullable', Rule::exists('units', 'id')],
                                       'options' => fn () => Unit::where('is_active', true)->orderBy('code')->get()->mapWithKeys(fn ($u) => [$u->id => "{$u->code} — {$u->name}"])->all()],
            'default_tax_class_id' => ['label' => 'Default tax class', 'type' => 'select', 'empty' => 'None', 'rules' => ['nullable', Rule::exists('tax_classes', 'id')],
                                       'options' => fn () => TaxClass::where('is_active', true)->orderBy('name')->get()->mapWithKeys(fn ($t) => [$t->id => "{$t->name} ({$t->rate}%)"])->all()],
            'sort_order' => ['label' => 'Sort order', 'type' => 'number', 'default' => 0, 'rules' => ['nullable', 'integer', 'between:0,99999']],
            'is_active'  => ['label' => 'Active', 'type' => 'switch', 'default' => true, 'rules' => ['boolean']],
        ];
    }

    public function columns(): array
    {
        return [
            'path'     => ['label' => 'Category', 'value' => fn ($m) => '<span class="tree-depth-' . min($m->depth, 4) . '">' . self::strong($m->name, $m->depth ? $m->path : null) . '</span>',
                           'search' => ['name', 'path', 'code'], 'order' => 'path'],
            'code'     => ['label' => 'Code', 'value' => fn ($m) => '<span class="mono">' . e($m->code) . '</span>', 'order' => 'code'],
            'children' => ['label' => 'Sub-categories', 'value' => fn ($m) => e($m->children_count), 'order' => 'children_count', 'class' => 'text-end'],
            'defaults' => ['label' => 'Defaults', 'value' => fn ($m) => e(collect([$m->defaultUnit?->code, $m->defaultTaxClass?->code])->filter()->implode(' · ') ?: '—')],
            'status'   => ['label' => 'Status', 'value' => fn ($m) => self::activeBadge($m), 'order' => 'is_active'],
        ];
    }

    public function filters(): array
    {
        return [
            'parent' => [
                'label'   => 'Under',
                'options' => fn () => Category::orderBy('path')->pluck('path', 'id')->all(),
                'apply'   => function (Builder $q, $v) {
                    $root = Category::find($v);
                    $q->whereIn('id', $root ? array_merge([$root->id], $root->descendantIds()) : []);
                },
            ],
        ];
    }

    public function defaultOrder(Builder $query): void
    {
        $query->orderBy('path');
    }

    public function prepare(array $data, ?Model $record): array
    {
        $data = parent::prepare($data, $record);
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        if (! empty($data['parent_id']) && (Category::find($data['parent_id'])?->depth ?? 0) >= Category::MAX_DEPTH - 1) {
            throw \Illuminate\Validation\ValidationException::withMessages(['parent_id' => 'Categories can be at most ' . Category::MAX_DEPTH . ' levels deep.']);
        }

        return $data;
    }

    public function afterSave(Model $record, bool $created): void
    {
        $record->refreshPath(); // also refreshes all descendants after a rename or move
    }

    public function deleteBlocker(Model $record): ?string
    {
        $children = $record->children()->count();

        return $children ? "Category \"{$record->name}\" has {$children} sub-categor" . ($children === 1 ? 'y.' : 'ies.') : null;
    }
}
