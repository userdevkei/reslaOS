<?php

namespace App\Services\Catalogue;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\ProductAttributeValue;
use App\Models\ProductNumber;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Product master rules (M003): defaults, duplicate detection, activation checks, specs. */
class ProductService
{
    /** Create or update the core record. $data is validated input from the controller/import. */
    public function save(Product $product, array $data, ?User $by): Product
    {
        $category = Category::findOrFail($data['category_id']);

        if (array_key_exists('source', $data) && blank($data['source'])) {
            unset($data['source']);   // keep the stored provenance (column default "manual" on create)
        }

        $data['base_unit_id'] ??= $category->default_unit_id;
        $data['tax_class_id'] ??= $category->default_tax_class_id;

        if (empty($data['genuineness'])) {
            $brandType = filled($data['brand_id'] ?? null) ? Brand::whereKey($data['brand_id'])->value('type') : null;
            $data['genuineness'] = $brandType === 'aftermarket' ? 'aftermarket' : 'genuine';
        }

        if (! $data['base_unit_id'] || ! $data['tax_class_id']) {
            throw ValidationException::withMessages([
                $data['base_unit_id'] ? 'tax_class_id' : 'base_unit_id' => 'Choose a value (the category has no default).',
            ]);
        }

        if ($block = $this->hardDuplicate($data['oem_number'] ?? null, $data['brand_id'] ?? null, $product)) {
            throw ValidationException::withMessages(['oem_number' => $block]);
        }

        // The status is changed through changeStatus() so activation rules always run.
        $status = $data['status'] ?? null;
        unset($data['status']);

        return DB::transaction(function () use ($product, $data, $by, $status) {
            $creating = ! $product->exists;
            $product->fill($data);
            $product->updated_by = $by?->id;
            if ($creating) {
                $product->created_by = $by?->id;
                $product->status     = 'draft';
            }
            $product->save();

            if ($status && $status !== $product->status) {
                $this->changeStatus($product, $status);
            }

            return $product;
        });
    }

    /**
     * Same OEM number + same brand on another product = the same part entered twice. Blocked.
     * (A genuine part and its aftermarket equivalents may share the OEM number as a cross-reference.)
     */
    public function hardDuplicate(?string $oemNumber, ?string $brandId, ?Product $except = null): ?string
    {
        $norm = PartNumber::normalise($oemNumber);
        if ($norm === null) {
            return null;
        }

        $other = Product::query()
            ->where('oem_number_norm', $norm)
            ->where(fn ($q) => $brandId ? $q->where('brand_id', $brandId) : $q->whereNull('brand_id'))
            ->when($except?->exists, fn ($q) => $q->whereKeyNot($except->getKey()))
            ->first();

        return $other ? "OEM number already used by {$other->sku} ({$other->name}) for the same brand." : null;
    }

    /**
     * Possible duplicates to warn about: number matches anywhere (OEM, alternates, SKU) or identical name.
     *
     * @return Collection<int, array{product: Product, reason: string}>
     */
    public function possibleDuplicates(?string $oemNumber, ?string $name, ?Product $except = null, array $extraNumbers = []): Collection
    {
        $found = collect();
        $add   = function (Product $p, string $reason) use ($found, $except) {
            if ($except?->exists && $p->is($except)) {
                return;
            }
            $found->put($p->id, ['product' => $p, 'reason' => isset($found[$p->id]) ? $found[$p->id]['reason'] . '; ' . $reason : $reason]);
        };

        foreach (array_filter(array_merge([$oemNumber], $extraNumbers)) as $number) {
            if (! $norm = PartNumber::normalise($number)) {
                continue;
            }
            Product::where('oem_number_norm', $norm)->orWhere('sku', $norm)->limit(10)->get()
                ->each(fn (Product $p) => $add($p, "OEM/SKU matches {$number}"));
            ProductNumber::with('product')->where('number_norm', $norm)->limit(10)->get()
                ->each(fn (ProductNumber $n) => $n->product && $add($n->product, "{$n->typeLabel()} matches {$number}"));
        }

        if (filled($name)) {
            Product::where('name', trim($name))->limit(10)->get()->each(fn (Product $p) => $add($p, 'Same name'));
        }

        return $found->values();
    }

    /** Reasons a product cannot be made active (empty = ok). */
    public function activationProblems(Product $product): array
    {
        $product->loadMissing(['category', 'baseUnit', 'taxClass', 'brand', 'specs']);
        $problems = [];

        if (! $product->category?->is_active)  $problems[] = 'Its category is inactive.';
        if (! $product->baseUnit?->is_active)  $problems[] = 'Its unit is inactive.';
        if (! $product->taxClass?->is_active)  $problems[] = 'Its tax class is inactive.';
        if ($product->brand && ! $product->brand->is_active) $problems[] = 'Its brand is inactive.';
        if ($product->effective_to && $product->effective_to->isPast()) $problems[] = 'Its effective-to date has passed.';

        $filled = $product->specs->filter(fn (ProductAttributeValue $v) => $v->attribute_id && $this->hasValue($v))->pluck('attribute_id')->all();
        $missing = ProductAttribute::query()->where('is_active', true)->where('is_required', true)
            ->forCategory($product->category)->whereNotIn('id', $filled)->orderBy('sort_order')->pluck('name');
        if ($missing->isNotEmpty()) {
            $problems[] = 'Required specifications missing: ' . $missing->implode(', ') . '.';
        }

        return $problems;
    }

    public function changeStatus(Product $product, string $status): void
    {
        if (! in_array($status, Product::MANUAL_STATUSES, true)) {
            throw ValidationException::withMessages(['status' => 'That status is set by the system.']);
        }
        if ($status === 'active' && ($problems = $this->activationProblems($product))) {
            throw ValidationException::withMessages(['status' => 'Cannot activate: ' . implode(' ', $problems)]);
        }
        if ($product->status === 'superseded' && $status === 'active'
            && $product->supersededBy()->inEffect()->where('type', 'replaced')->exists()) {
            throw ValidationException::withMessages(['status' => 'A verified supersession is in effect. End it first (Supersession tab).']);
        }

        $product->forceFill(['status' => $status])->save();
    }

    /** Reason a product cannot be deleted (null = deletable). Only unused drafts may be deleted. */
    public function deleteBlocker(Product $product): ?string
    {
        if ($product->status !== 'draft') {
            return 'Only draft products can be deleted. Set it to inactive or discontinued instead.';
        }
        if ($product->supersededBy()->exists() || $product->supersedes()->exists()) {
            return 'It is part of a supersession chain.';
        }

        return null;
    }

    /* ======================= Specifications ======================= */

    /** Attributes a product of this category is expected to carry, in display order. */
    public function templateAttributes(?Category $category): Collection
    {
        return ProductAttribute::query()->where('is_active', true)->forCategory($category)->orderBy('sort_order')->orderBy('name')->get();
    }

    /**
     * Replace the product's specs.
     *   $attributes: [attribute_id => ['value' => mixed, 'source' => ?string]]  (library attributes)
     *   $features:   [['label' =>, 'value' =>, 'unit' =>, 'source' =>], …]       (free-form, this product only)
     */
    public function syncSpecs(Product $product, array $attributes, array $features): void
    {
        $library = ProductAttribute::whereIn('id', array_keys($attributes))->get()->keyBy('id');
        $errors  = [];
        $rows    = [];
        $order   = 0;

        foreach ($attributes as $attributeId => $input) {
            $attribute = $library->get($attributeId);
            if (! $attribute) {
                continue;
            }
            $value = is_array($input) ? ($input['value'] ?? null) : $input;
            if ($this->isBlank($value)) {
                continue;
            }
            try {
                $rows[] = ['attribute_id' => $attribute->id, 'label' => null, 'unit' => null, 'source' => $this->clean($input['source'] ?? null, 120), 'sort_order' => $order += 10]
                    + $this->typedValue($attribute, $value);
            } catch (\InvalidArgumentException $e) {
                $errors["attributes.{$attributeId}.value"] = $attribute->name . ': ' . $e->getMessage();
            }
        }

        $labels = [];
        foreach (array_values($features) as $i => $feature) {
            $label = $this->clean($feature['label'] ?? null, 120);
            $value = $this->clean($feature['value'] ?? null, 500);
            if ($label === null && $value === null) {
                continue;
            }
            if ($label === null || $value === null) {
                $errors["features.{$i}.label"] = 'Each feature needs both a name and a value.';
                continue;
            }
            if (isset($labels[mb_strtolower($label)]) || $library->contains(fn ($a) => mb_strtolower($a->name) === mb_strtolower($label))) {
                $errors["features.{$i}.label"] = "\"{$label}\" is listed twice.";
                continue;
            }
            $labels[mb_strtolower($label)] = true;
            $rows[] = [
                'attribute_id' => null, 'label' => $label, 'unit' => $this->clean($feature['unit'] ?? null, 20),
                'value_text' => $value, 'value_number' => is_numeric($value) ? (float) $value : null,
                'value_bool' => null, 'value_date' => null, 'value_json' => null,
                'source' => $this->clean($feature['source'] ?? null, 120), 'sort_order' => $order += 10,
            ];
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($product, $rows) {
            $existing = $product->specs()->get();
            $keep     = [];

            foreach ($rows as $row) {
                $match = $existing->first(fn (ProductAttributeValue $v) => $row['attribute_id']
                    ? $v->attribute_id === $row['attribute_id']
                    : ($v->attribute_id === null && mb_strtolower((string) $v->label) === mb_strtolower($row['label'])));

                $model = $match ?? new ProductAttributeValue(['product_id' => $product->id]);
                $model->fill($row)->save();                 // audited per spec, only when it really changed
                $keep[] = $model->id;
            }

            $existing->whereNotIn('id', $keep)->each->delete();
        });
    }

    /** Convert raw input to the typed columns. @throws \InvalidArgumentException */
    public function typedValue(ProductAttribute $attribute, mixed $value): array
    {
        $out = ['value_text' => null, 'value_number' => null, 'value_bool' => null, 'value_date' => null, 'value_json' => null];

        switch ($attribute->data_type) {
            case 'number':
                $v = str_replace([',', ' '], '', (string) $value);
                if (! is_numeric($v)) throw new \InvalidArgumentException('must be a number.');
                $out['value_number'] = (float) $v;
                $out['value_text']   = rtrim(rtrim(number_format((float) $v, 6, '.', ''), '0'), '.');
                break;
            case 'boolean':
                $b = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if ($b === null) throw new \InvalidArgumentException('must be yes or no.');
                $out['value_bool'] = $b;
                $out['value_text'] = $b ? 'Yes' : 'No';
                break;
            case 'date':
                try { $d = Carbon::parse((string) $value); } catch (\Throwable) { throw new \InvalidArgumentException('must be a date.'); }
                $out['value_date'] = $d->toDateString();
                $out['value_text'] = $d->toDateString();
                break;
            case 'select':
                $match = $this->option($attribute, (string) $value);
                if ($match === null) throw new \InvalidArgumentException('choose one of the listed options.');
                $out['value_text'] = $match;
                break;
            case 'multiselect':
                $list = is_array($value) ? $value : preg_split('/\s*[;|]\s*/', (string) $value);
                $picked = [];
                foreach (array_filter(array_map('trim', $list), 'strlen') as $item) {
                    $match = $this->option($attribute, $item);
                    if ($match === null) throw new \InvalidArgumentException("\"{$item}\" is not one of the options.");
                    $picked[$match] = $match;
                }
                $out['value_json'] = array_values($picked);
                $out['value_text'] = mb_substr(implode(', ', $picked), 0, 500);
                break;
            default:
                $out['value_text'] = $this->clean((string) $value, 500);
        }

        return $out;
    }

    private function option(ProductAttribute $attribute, string $value): ?string
    {
        foreach ((array) $attribute->options as $option) {
            if (mb_strtolower(trim($option)) === mb_strtolower(trim($value))) {
                return $option;
            }
        }

        return null;
    }

    private function hasValue(ProductAttributeValue $v): bool
    {
        return $v->value_text !== null || $v->value_bool !== null || $v->value_date !== null || ! empty($v->value_json);
    }

    private function isBlank(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '') || (is_array($value) && array_filter($value, 'strlen') === []);
    }

    private function clean(?string $value, int $max): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' || $value === null ? null : mb_substr($value, 0, $max);
    }
}
