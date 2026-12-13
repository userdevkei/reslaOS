<?php

namespace App\Setup\Resources;

use App\Models\Category;
use App\Models\TaxClass;
use App\Support\Crud\CrudResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * VAT classes. eTIMS codes follow KRA's tax-type letters (A exempt, B 16%, C zero-rated, D non-VAT, E 8%) —
 * PAUSE-04: confirm the mapping with Polparts' accountant before any live eTIMS submission.
 */
class TaxClassResource extends CrudResource
{
    public const TREATMENTS = ['standard' => 'Standard rated', 'zero_rated' => 'Zero rated', 'exempt' => 'Exempt', 'non_vat' => 'Non-VAT'];
    public const ETIMS      = ['A' => 'A — Exempt', 'B' => 'B — 16%', 'C' => 'C — Zero rated', 'D' => 'D — Non-VAT', 'E' => 'E — 8%'];

    public function key(): string { return 'tax-classes'; }
    public function model(): string { return TaxClass::class; }
    public function singular(): string { return 'Tax class'; }
    public function plural(): string { return 'Tax classes'; }
    public function group(): string { return 'catalogue_setup'; }
    public function icon(): string { return 'percent'; }
    public function description(): string { return 'VAT treatment applied to products and invoice lines. Confirm rates and eTIMS codes with the accountant (PAUSE-04).'; }

    public function fields(?Model $record): array
    {
        return [
            'code'       => ['label' => 'Code', 'required' => true, 'rules' => ['required', ...self::codeRule(), Rule::unique('tax_classes', 'code')->ignore($record?->id)], 'placeholder' => 'VAT16'],
            'name'       => ['label' => 'Name', 'required' => true, 'rules' => ['required', 'string', 'max:80'], 'placeholder' => 'VAT 16%'],
            'treatment'  => ['label' => 'Treatment', 'type' => 'select', 'required' => true, 'default' => 'standard', 'options' => fn () => self::TREATMENTS, 'rules' => ['required', Rule::in(array_keys(self::TREATMENTS))]],
            'rate'       => ['label' => 'Rate (%)', 'type' => 'decimal', 'required' => true, 'default' => 0, 'rules' => ['required', 'numeric', 'between:0,100', function ($a, $v, $fail) {
                                if (request('treatment') !== 'standard' && (float) $v !== 0.0) {
                                    $fail('Zero-rated, exempt and non-VAT classes must have a 0% rate.');
                                }
                            }]],
            'etims_code' => ['label' => 'eTIMS tax type', 'type' => 'select', 'empty' => 'Not mapped', 'options' => fn () => self::ETIMS, 'rules' => ['nullable', Rule::in(array_keys(self::ETIMS))]],
            'is_default' => ['label' => 'Default for new products', 'type' => 'switch', 'rules' => ['boolean']],
            'is_active'  => ['label' => 'Active', 'type' => 'switch', 'default' => true, 'rules' => ['boolean']],
        ];
    }

    public function columns(): array
    {
        return [
            'code'      => ['label' => 'Code', 'value' => fn ($m) => '<span class="mono strong">' . e($m->code) . '</span>' . ($m->is_default ? ' <span class="badge badge-info">Default</span>' : ''), 'search' => ['code'], 'order' => 'code'],
            'name'      => ['label' => 'Name', 'value' => fn ($m) => e($m->name), 'search' => ['name'], 'order' => 'name'],
            'treatment' => ['label' => 'Treatment', 'value' => fn ($m) => e(self::TREATMENTS[$m->treatment] ?? $m->treatment), 'order' => 'treatment'],
            'rate'      => ['label' => 'Rate', 'value' => fn ($m) => e(rtrim(rtrim((string) $m->rate, '0'), '.') . '%'), 'order' => 'rate', 'class' => 'text-end'],
            'etims'     => ['label' => 'eTIMS', 'value' => fn ($m) => e($m->etims_code ?? '—')],
            'status'    => ['label' => 'Status', 'value' => fn ($m) => self::activeBadge($m), 'order' => 'is_active'],
        ];
    }

    public function prepare(array $data, ?Model $record): array
    {
        $data = parent::prepare($data, $record);
        if ($data['is_default'] ?? false) {
            $data['is_active'] = true; // the default must be usable
        }

        return $data;
    }

    public function afterSave(Model $record, bool $created): void
    {
        if ($record->is_default) {
            TaxClass::whereKeyNot($record->id)->where('is_default', true)->get()->each(fn ($t) => $t->forceFill(['is_default' => false])->save());
        }
    }

    public function deleteBlocker(Model $record): ?string
    {
        if ($record->is_default) {
            return 'This is the default tax class. Make another class the default first.';
        }

        return Category::where('default_tax_class_id', $record->id)->exists() ? "Tax class {$record->code} is a category default." : null;
    }
}
