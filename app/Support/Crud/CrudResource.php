<?php

namespace App\Support\Crud;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Describes one setup table for the generic SetupController: fields, list columns, filters, rules.
 * Adding a new setup table = one subclass + one line in config/setup.php. No new controller or views.
 *
 * Field definition:  'name' => [
 *     'label' => 'Name', 'type' => text|textarea|number|decimal|email|tel|url|select|switch,
 *     'rules' => [...], 'options' => fn () => [value => label], 'placeholder' => '…', 'hint' => '…',
 *     'default' => …, 'full' => bool (span both columns), 'empty' => 'None' (select: blank option label),
 *     'value' => fn (Model $m) => …   (value shown in the form when it isn't the raw attribute, e.g. JSON → lines),
 *     'each'  => [...]                (multiselect: rules for every item),  'show_if' => 'field:v1|v2',
 * ]
 * Types also include multiselect (name[]). Values that are not columns (pivots) should be pulled out in prepare()
 * into $this->pending and written in afterSave().
 * Column definition: 'key' => ['label' => …, 'value' => fn (Model $m) => html (escape!), 'search' => [cols]|Closure,
 *                              'order' => 'col'|Closure, 'class' => 'text-end']
 */
abstract class CrudResource
{
    /** Scratch space between prepare() and afterSave() (pivot data, etc.). */
    protected array $pending = [];

    abstract public function key(): string;          // URL segment, e.g. "warehouses"

    abstract public function model(): string;        // Eloquent class

    abstract public function singular(): string;

    abstract public function plural(): string;

    abstract public function group(): string;        // permission group: "{group}.view" / "{group}.manage"

    abstract public function fields(?Model $record): array;

    abstract public function columns(): array;

    public function icon(): string
    {
        return 'box';
    }

    public function description(): string
    {
        return '';
    }

    public function permission(string $ability): string
    {
        return $this->group() . '.' . $ability;
    }

    public function query(): Builder
    {
        return ($this->model())::query();
    }

    public function defaultOrder(Builder $query): void
    {
        $query->orderBy('name');
    }

    /** Extra list filters: name => ['label' => …, 'options' => [v => label], 'apply' => fn (Builder, $value)] */
    public function filters(): array
    {
        return [];
    }

    /** Normalise validated input before saving (uppercase codes, casts…). */
    public function prepare(array $data, ?Model $record): array
    {
        if (isset($data['code'])) {
            $data['code'] = strtoupper(trim($data['code']));
        }

        return $data;
    }

    public function afterSave(Model $record, bool $created): void
    {
    }

    /** Reason the record can't be deleted (null = deletable). Prefer deactivating records that are in use. */
    public function deleteBlocker(Model $record): ?string
    {
        return null;
    }

    /** Tables with an is_active column get the Active/Inactive/All filter and badge. */
    public function hasActiveFlag(): bool
    {
        return true;
    }

    public function label(Model $record): string
    {
        return method_exists($record, 'getAuditLabel') ? $record->getAuditLabel() : (string) $record->getKey();
    }

    /* ---------- helpers for subclasses ---------- */

    protected static function activeBadge(Model $m): string
    {
        return $m->is_active ? '<span class="badge badge-success">Active</span>' : '<span class="badge">Inactive</span>';
    }

    protected static function codeRule(): array
    {
        return ['regex:/^[A-Za-z0-9][A-Za-z0-9\-_.\/]{0,19}$/'];
    }

    protected static function strong(?string $text, ?string $sub = null): string
    {
        return '<div class="strong">' . e($text) . '</div>' . ($sub ? '<div class="muted small">' . e($sub) . '</div>' : '');
    }
}
