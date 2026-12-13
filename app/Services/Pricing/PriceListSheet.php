<?php

namespace App\Services\Pricing;

use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use App\Models\User;
use App\Support\SheetReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * Price list Excel round trip: the template lists every active product with its current price on the list
 * (one row per quantity break); fill new_price to add or change a price. All-or-nothing; "check only" validates.
 */
class PriceListSheet
{
    public const COLUMNS = ['sku', 'name', 'unit', 'vat_rate', 'cost', 'current_price', 'new_price', 'min_quantity', 'valid_from', 'valid_to'];

    public function template(PriceList $list, bool $withCost): Spreadsheet
    {
        $products = Product::with(['baseUnit:id,code', 'taxClass:id,rate'])->where('status', 'active')->orderBy('sku')
            ->get(['id', 'sku', 'name', 'base_unit_id', 'tax_class_id']);
        $today = today()->toDateString();
        $items = PriceListItem::where('price_list_id', $list->id)
            ->where(fn ($w) => $w->whereNull('valid_from')->orWhere('valid_from', '<=', $today))
            ->where(fn ($w) => $w->whereNull('valid_to')->orWhere('valid_to', '>=', $today))
            ->orderBy('min_quantity')->get()->groupBy('product_id');
        $costs = $withCost ? DB::table('product_costs')->pluck('avg_cost', 'product_id') : collect();

        [$book, $sheet] = SheetReader::book('Prices', self::COLUMNS, [0]);
        $rows = [];
        foreach ($products as $p) {
            $base = [$p->sku, $p->name, $p->baseUnit?->code, (string) (float) ($p->taxClass?->rate ?? 0),
                     $withCost && isset($costs[$p->id]) && (float) $costs[$p->id] > 0 ? (string) round((float) $costs[$p->id], 2) : null];
            $current = $items->get($p->id, collect())->unique('min_quantity');
            if ($current->isEmpty()) {
                $rows[] = [...$base, null, null, '1', null, null];
            }
            foreach ($current as $i) {
                $rows[] = [...$base, (string) round((float) $i->price, 2), null, rtrim(rtrim((string) $i->min_quantity, '0'), '.'), null, $i->valid_to?->toDateString()];
            }
        }
        $sheet->fromArray($rows, null, 'A2', true);
        SheetReader::finish($sheet, count(self::COLUMNS), [6, 7, 8, 9]);
        SheetReader::reference($book, [
            "Price list {$list->code} — {$list->name}" => [
                ['Prices', 'KES, ' . ($list->prices_include_vat ? 'INCLUDING' : 'excluding') . ' VAT (as set on the list).'],
                ['new_price', 'Fill to add or change the price. Blank = leave as it is.'],
                ['min_quantity', 'Quantity break: the price applies from this many units (1 = normal price). Add rows for more breaks.'],
                ['valid_from', 'Optional YYYY-MM-DD. A future date schedules a price change; the current price stays until then.'],
                ['valid_to', 'Optional YYYY-MM-DD end date.'],
                ['cost', $withCost ? 'Average cost for reference (not imported).' : 'Hidden — you do not have permission to see cost.'],
                ['Upload', 'Sales → Pricing → this list → Upload. Tick "Check only" first to validate without saving.'],
            ],
        ]);

        return $book;
    }

    /** @return array{created: int, updated: int, unchanged: int, check_only: bool} */
    public function import(PriceList $list, UploadedFile $file, bool $checkOnly, User $by): array
    {
        $rows = SheetReader::rows($file, ['sku', 'new_price'], (int) config('inventory.products.import_max_rows', 5000));
        $products = Product::whereIn('sku', collect($rows)->pluck('sku')->filter()->map(fn ($s) => strtoupper($s))->unique())
            ->get(['id', 'sku', 'status'])->keyBy(fn ($p) => strtoupper($p->sku));

        $errors = [];
        $plan = [];
        $seen = [];
        foreach ($rows as $r => $row) {
            $price = SheetReader::number($row['new_price'] ?? null);
            if ($price === null) {
                continue;
            }
            $product = $products->get(strtoupper((string) ($row['sku'] ?? '')));
            $min  = SheetReader::number($row['min_quantity'] ?? null) ?? 1.0;
            $from = SheetReader::date($row['valid_from'] ?? null);
            $to   = SheetReader::date($row['valid_to'] ?? null);
            $msg = match (true) {
                ! $product => "SKU \"{$row['sku']}\" not found",
                $price === false || $price <= 0 => 'new_price must be a number above 0',
                $min === false || $min <= 0 => 'min_quantity must be above 0',
                $from === false => 'valid_from is not a date (use YYYY-MM-DD)',
                $to === false => 'valid_to is not a date (use YYYY-MM-DD)',
                $from && $to && $to < $from => 'valid_to is before valid_from',
                default => null,
            };
            $key = ($product?->id ?? '') . '|' . $min . '|' . $from;
            if (! $msg && isset($seen[$key])) {
                $msg = "same product, quantity and start date as row {$seen[$key]}";
            }
            if ($msg) {
                $errors[] = "Row {$r}: {$msg}.";
                continue;
            }
            $seen[$key] = $r;
            $plan[] = ['product_id' => $product->id, 'min_quantity' => round($min, 4), 'valid_from' => $from, 'valid_to' => $to, 'price' => round($price, 4)];
        }
        if ($errors) {
            throw ValidationException::withMessages(['file' => array_slice($errors, 0, 50)]);
        }
        if (! $plan) {
            throw ValidationException::withMessages(['file' => 'No prices to load — fill new_price on at least one row.']);
        }

        $counts = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'check_only' => $checkOnly];
        DB::transaction(function () use ($list, $plan, $checkOnly, $by, $file, &$counts) {
            foreach ($plan as $p) {
                $item = PriceListItem::where(['price_list_id' => $list->id, 'product_id' => $p['product_id'], 'min_quantity' => $p['min_quantity'], 'valid_from' => $p['valid_from']])->first();
                if ($item && abs((float) $item->price - $p['price']) < 0.00005 && $item->valid_to?->toDateString() === $p['valid_to']) {
                    $counts['unchanged']++;
                    continue;
                }
                $counts[$item ? 'updated' : 'created']++;
                if (! $checkOnly) {
                    ($item ?? new PriceListItem(['price_list_id' => $list->id, 'product_id' => $p['product_id'], 'min_quantity' => $p['min_quantity'], 'valid_from' => $p['valid_from']]))
                        ->fill(['price' => $p['price'], 'valid_to' => $p['valid_to'], 'updated_by' => $by->id])->save();
                }
            }
            if (! $checkOnly) {
                audit('updated', "Price list {$list->code}: {$counts['created']} added, {$counts['updated']} changed from {$file->getClientOriginalName()}", $list, [], [], $counts);
            }
        });

        return $counts;
    }
}
