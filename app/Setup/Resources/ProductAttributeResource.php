<?php

namespace App\Setup\Resources;

use App\Models\Category;
use App\Models\ProductAttribute;
use App\Support\Crud\CrudResource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * Attribute library: reusable, typed specifications. Assign them to categories so every product in that
 * category (and its sub-categories) gets the field; products can also carry free-form features of their own.
 */
class ProductAttributeResource extends CrudResource
{
    public function key(): string { return 'product-attributes'; }
    public function model(): string { return ProductAttribute::class; }
    public function singular(): string { return 'Specification attribute'; }
    public function plural(): string { return 'Spec attributes'; }
    public function group(): string { return 'catalogue_setup'; }
    public function icon(): string { return 'sliders'; }
    public function description(): string { return 'Typed specifications (size, thread, voltage, viscosity…). Assign to categories; products inherit them from parent categories.'; }

    public function query(): Builder
    {
        return ProductAttribute::query()->with('categories:id,path,name')->withCount('values');
    }

    public function fields(?Model $record): array
    {
        $locked = $record && $record->values()->exists();   // type cannot change once products use it

        return [
            'code'          => ['label' => 'Code', 'required' => true, 'placeholder' => 'THREAD',
                                'rules' => ['required', 'regex:/^[A-Za-z][A-Za-z0-9_]{0,29}$/', Rule::unique('product_attributes', 'code')->ignore($record?->id)],
                                'hint' => 'Letters, digits and _ only. Used as the Excel column "spec:CODE".'],
            'name'          => ['label' => 'Name', 'required' => true, 'rules' => ['required', 'string', 'max:120'], 'placeholder' => 'Thread size'],
            'data_type'     => ['label' => 'Type', 'type' => 'select', 'required' => true, 'default' => 'text',
                                'options' => fn () => $locked ? [$record->data_type => ProductAttribute::TYPES[$record->data_type]] : ProductAttribute::TYPES,
                                'rules' => ['required', Rule::in($locked ? [$record->data_type] : array_keys(ProductAttribute::TYPES))],
                                'hint' => $locked ? 'Locked: products already use this attribute.' : null],
            'unit'          => ['label' => 'Unit', 'rules' => ['nullable', 'string', 'max:20'], 'placeholder' => 'mm, V, Ah, L', 'show_if' => 'data_type:text|number'],
            'options'       => ['label' => 'Options (one per line)', 'type' => 'textarea', 'show_if' => 'data_type:select|multiselect',
                                'value' => fn (ProductAttribute $a) => implode("\n", (array) $a->options),
                                'rules' => ['nullable', 'required_if:data_type,select,multiselect', 'string', 'max:5000'],
                                'hint' => 'e.g. Front, Rear, Left, Right. Removing an option does not change products that already use it.'],
            'categories'    => ['label' => 'Categories', 'type' => 'multiselect', 'full' => true, 'placeholder' => 'Choose categories…',
                                'value' => fn (ProductAttribute $a) => $a->categories->pluck('id')->all(),
                                'options' => fn () => Category::where('is_active', true)->orderBy('path')->pluck('path', 'id')->all(),
                                'rules' => ['nullable', 'array'], 'each' => [Rule::exists('categories', 'id')],
                                'hint' => 'Products in these categories — and their sub-categories — show this field. Leave empty to offer it only on request.'],
            'hint'          => ['label' => 'Help text', 'rules' => ['nullable', 'string', 'max:190'], 'full' => true, 'placeholder' => 'Shown under the field on the product form'],
            'sort_order'    => ['label' => 'Sort order', 'type' => 'number', 'default' => 0, 'rules' => ['nullable', 'integer', 'between:0,99999']],
            'is_required'   => ['label' => 'Required before a product can be activated', 'type' => 'switch', 'rules' => ['boolean'],
                                'hint' => 'Applies only to products in the categories above.'],
            'is_filterable' => ['label' => 'Use as a search filter', 'type' => 'switch', 'rules' => ['boolean']],
            'is_active'     => ['label' => 'Active', 'type' => 'switch', 'default' => true, 'rules' => ['boolean']],
        ];
    }

    public function columns(): array
    {
        return [
            'name'       => ['label' => 'Attribute', 'value' => fn ($m) => self::strong($m->displayName(), $m->hint), 'search' => ['name', 'code'], 'order' => 'name'],
            'code'       => ['label' => 'Code', 'value' => fn ($m) => '<span class="mono">' . e($m->code) . '</span>', 'order' => 'code'],
            'type'       => ['label' => 'Type', 'value' => fn ($m) => e(ProductAttribute::TYPES[$m->data_type] ?? $m->data_type)
                                . ($m->hasOptions() ? '<div class="muted small">' . e(implode(', ', array_slice((array) $m->options, 0, 6))) . (count((array) $m->options) > 6 ? '…' : '') . '</div>' : ''), 'order' => 'data_type'],
            'categories' => ['label' => 'Categories', 'value' => fn ($m) => $m->categories->isEmpty() ? '<span class="muted">On request</span>' : e($m->categories->pluck('name')->implode(', '))],
            'flags'      => ['label' => 'Rules', 'value' => fn ($m) => collect([$m->is_required ? '<span class="badge badge-warning">Required</span>' : null, $m->is_filterable ? '<span class="badge badge-info">Filter</span>' : null])->filter()->implode(' ') ?: '—'],
            'used'       => ['label' => 'Products', 'value' => fn ($m) => e($m->values_count), 'order' => 'values_count', 'class' => 'text-end'],
            'status'     => ['label' => 'Status', 'value' => fn ($m) => self::activeBadge($m), 'order' => 'is_active'],
        ];
    }

    public function filters(): array
    {
        return [
            'category' => [
                'label'   => 'Category',
                'options' => fn () => Category::orderBy('path')->pluck('path', 'id')->all(),
                'apply'   => fn (Builder $q, $v) => $q->whereHas('categories', fn ($c) => $c->where('categories.id', $v)),
            ],
            'data_type' => [
                'label'   => 'Type',
                'options' => fn () => ProductAttribute::TYPES,
                'apply'   => fn (Builder $q, $v) => $q->where('data_type', $v),
            ],
        ];
    }

    public function defaultOrder(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('name');
    }

    public function prepare(array $data, ?Model $record): array
    {
        $data = parent::prepare($data, $record);

        $this->pending['categories'] = $data['categories'] ?? [];
        unset($data['categories']);

        if (in_array($data['data_type'], ['select', 'multiselect'], true)) {
            $lines = preg_split('/\r\n|\r|\n/', (string) ($data['options'] ?? ''));
            $data['options'] = array_values(array_unique(array_filter(array_map(fn ($l) => mb_substr(trim($l), 0, 120), $lines), 'strlen')));
            $data['unit'] = null;
        } else {
            $data['options'] = null;
        }
        if (in_array($data['data_type'], ['boolean', 'date'], true)) {
            $data['unit'] = null;
        }

        return $data;
    }

    public function afterSave(Model $record, bool $created): void
    {
        $before  = $created ? [] : $record->categories()->pluck('categories.id')->sort()->values()->all();
        $after   = collect($this->pending['categories'] ?? [])->sort()->values()->all();
        $record->categories()->sync($after);

        if ($before !== $after) {
            $names = fn (array $ids) => Category::whereIn('id', $ids)->orderBy('path')->pluck('path')->all();
            audit('updated', "Updated Specification attribute {$record->name}: categories", $record, ['categories' => $names($before)], ['categories' => $names($after)]);
        }
    }

    public function deleteBlocker(Model $record): ?string
    {
        $count = $record->values()->count();

        return $count ? "{$count} " . str('product')->plural($count) . ' use this attribute.' : null;
    }

    public function label(Model $record): string
    {
        return $record->name;
    }
}
