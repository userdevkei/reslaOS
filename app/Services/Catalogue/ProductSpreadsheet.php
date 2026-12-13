<?php

namespace App\Services\Catalogue;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\ProductAttributeValue;
use App\Models\ProductNumber;
use App\Models\TaxClass;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Bulk import / export of the product master (Excel or CSV). Requires: composer require phpoffice/phpspreadsheet
 *
 * One sheet, one row per product, matched on SKU (new SKU = create, existing = update).
 * Library specs are columns named "spec:CODE". Export writes the same layout, so export → edit → import round-trips.
 * Imports are all-or-nothing: any row error rolls the whole file back.
 * Never removed by import: alternate numbers (added only), specs left blank (unchanged), fitment, images.
 */
class ProductSpreadsheet
{
    public const COLUMNS = [
        'sku'               => 'Unique stock code. New SKU = new product.',
        'name'              => 'Product name',
        'description'       => 'Optional',
        'product_type'      => 'stock | non_stock | service',
        'category_code'     => 'Category code (Setup → Categories)',
        'brand_code'        => 'Optional brand code',
        'genuineness'       => 'genuine | oem_equivalent | aftermarket (blank = from brand)',
        'oem_number'        => 'Primary OEM part number',
        'alternate_numbers' => 'OEM alternates separated by ; (added, never removed)',
        'unit_code'         => 'Blank = category default',
        'tax_class_code'    => 'Blank = category default',
        'tracking'          => 'none | batch | serial',
        'reorder_level'     => 'Optional number',
        'reorder_qty'       => 'Optional number',
        'status'            => 'draft | active | inactive | discontinued',
        'effective_from'    => 'YYYY-MM-DD, optional',
        'effective_to'      => 'YYYY-MM-DD, optional',
        'source_reference'  => 'Catalogue page / supplier list reference',
    ];

    public function __construct(private ProductService $products) {}

    /* ============================ Export ============================ */

    public function export(Builder $query): Spreadsheet
    {
        $attributes = ProductAttribute::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();
        [$book, $sheet] = $this->sheetWithHeaders($attributes);

        $row = 2;
        $query->with(['category:id,code', 'brand:id,code', 'baseUnit:id,code', 'taxClass:id,code', 'numbers', 'specs.attribute'])
            ->orderBy('sku')
            ->chunk(500, function (Collection $chunk) use ($sheet, $attributes, &$row) {
                foreach ($chunk as $p) {
                    $specs  = $p->specs->whereNotNull('attribute_id')->keyBy('attribute_id');
                    $values = [
                        $p->sku, $p->name, $p->description, $p->product_type, $p->category?->code, $p->brand?->code,
                        $p->genuineness, $p->oem_number,
                        $p->numbers->where('type', 'oem_alt')->pluck('number')->implode('; '),
                        $p->baseUnit?->code, $p->taxClass?->code, $p->tracking,
                        $p->reorder_level === null ? null : (float) $p->reorder_level,
                        $p->reorder_qty === null ? null : (float) $p->reorder_qty,
                        $p->status, $p->effective_from?->toDateString(), $p->effective_to?->toDateString(), $p->source_reference,
                    ];
                    foreach ($attributes as $a) {
                        $v = $specs->get($a->id);
                        $values[] = $v ? ($a->data_type === 'multiselect' ? implode('; ', (array) $v->value_json) : $v->value_text) : null;
                    }
                    $sheet->fromArray([$values], null, 'A' . $row++, true);
                }
            });

        $this->finish($sheet, count(self::COLUMNS) + $attributes->count());

        return $book;
    }

    public function template(): Spreadsheet
    {
        $attributes = ProductAttribute::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();
        [$book, $sheet] = $this->sheetWithHeaders($attributes);

        $sheet->fromArray([[
            'EXAMPLE-001', 'Oil filter element', null, 'stock', Category::where('is_active', true)->orderBy('path')->value('code'),
            Brand::where('is_active', true)->orderBy('code')->value('code'), null, '8-97123-456-0', null, null, null, 'none', null, null, 'draft',
        ]], null, 'A2', true);
        $this->finish($sheet, count(self::COLUMNS) + $attributes->count());

        // Reference sheet: valid codes and column help.
        $ref = $book->createSheet();
        $ref->setTitle('Reference');
        $lists = [
            'Columns'     => collect(self::COLUMNS)->map(fn ($help, $col) => [$col, $help])->values()->all(),
            'Categories'  => Category::where('is_active', true)->orderBy('path')->get(['code', 'path'])->map(fn ($c) => [$c->code, $c->path])->all(),
            'Brands'      => Brand::where('is_active', true)->orderBy('code')->get(['code', 'name'])->map(fn ($b) => [$b->code, $b->name])->all(),
            'Units'       => Unit::where('is_active', true)->orderBy('code')->get(['code', 'name'])->map(fn ($u) => [$u->code, $u->name])->all(),
            'Tax classes' => TaxClass::where('is_active', true)->orderBy('code')->get(['code', 'name'])->map(fn ($t) => [$t->code, $t->name])->all(),
            'Specs'       => $attributes->map(fn ($a) => ['spec:' . $a->code, $a->displayName() . ' — ' . ProductAttribute::TYPES[$a->data_type] . ($a->hasOptions() ? ': ' . implode(' | ', (array) $a->options) : '')])->all(),
        ];
        $r = 1;
        foreach ($lists as $title => $rows) {
            $ref->setCellValue('A' . $r, $title);
            $ref->getStyle('A' . $r)->getFont()->setBold(true);
            $r++;
            foreach ($rows as $line) {
                $ref->fromArray([$line], null, 'A' . $r++, true);
            }
            $r++;
        }
        $ref->getColumnDimension('A')->setWidth(28);
        $ref->getColumnDimension('B')->setWidth(90);
        $book->setActiveSheetIndex(0);

        return $book;
    }

    public function writer(Spreadsheet $book): Xlsx
    {
        return new Xlsx($book);
    }

    /* ============================ Import ============================ */

    /**
     * @return array{ok: bool, dry_run: bool, created: int, updated: int, rows: int, errors: array<int, string[]>}
     */
    public function import(UploadedFile $file, bool $dryRun, ?User $by): array
    {
        $rows = $this->readRows($file);
        $max  = (int) config('inventory.products.import_max_rows', 5000);
        if (count($rows) > $max) {
            throw ValidationException::withMessages(['file' => "The file has " . count($rows) . " rows; the limit is {$max}. Split it."]);
        }
        if ($rows === []) {
            throw ValidationException::withMessages(['file' => 'No product rows found under the header row.']);
        }

        $lookups = [
            'category' => Category::pluck('id', 'code')->mapWithKeys(fn ($id, $code) => [strtoupper($code) => $id]),
            'brand'    => Brand::pluck('id', 'code')->mapWithKeys(fn ($id, $code) => [strtoupper($code) => $id]),
            'unit'     => Unit::pluck('id', 'code')->mapWithKeys(fn ($id, $code) => [strtoupper($code) => $id]),
            'tax'      => TaxClass::pluck('id', 'code')->mapWithKeys(fn ($id, $code) => [strtoupper($code) => $id]),
        ];
        $attributes = ProductAttribute::all()->keyBy(fn ($a) => strtoupper($a->code));

        $errors = [];
        $created = $updated = 0;
        $seenSku = [];

        DB::beginTransaction();
        try {
            foreach ($rows as $line => $row) {
                try {
                    $sku = strtoupper(trim((string) ($row['sku'] ?? '')));
                    if (isset($seenSku[$sku]) && $sku !== '') {
                        throw ValidationException::withMessages(['sku' => "SKU {$sku} appears twice in the file (row {$seenSku[$sku]})."]);
                    }
                    $seenSku[$sku] = $line;

                    $product = Product::where('sku', $sku)->first() ?? new Product();
                    $data    = $this->rowData($row, $lookups, $product);
                    $status  = $data['status'];
                    unset($data['status']);

                    $isNew = ! $product->exists;
                    $this->products->save($product, $data, $by);

                    foreach ($this->splitNumbers($row['alternate_numbers'] ?? null) as $number) {
                        $norm = PartNumber::normalise($number);
                        if ($norm && ! $product->numbers()->where('type', 'oem_alt')->where('number_norm', $norm)->exists()) {
                            ProductNumber::create(['product_id' => $product->id, 'type' => 'oem_alt', 'number' => $number]);
                        }
                    }

                    foreach ($row as $column => $value) {
                        if (! str_starts_with($column, 'spec:') || $value === null || trim((string) $value) === '') {
                            continue;
                        }
                        $attribute = $attributes->get(strtoupper(substr($column, 5)));
                        if (! $attribute) {
                            throw ValidationException::withMessages([$column => "Unknown spec column {$column}."]);
                        }
                        try {
                            $typed = $this->products->typedValue($attribute, $value);
                        } catch (\InvalidArgumentException $e) {
                            throw ValidationException::withMessages([$column => $attribute->name . ' ' . $e->getMessage()]);
                        }
                        $spec = ProductAttributeValue::firstOrNew(['product_id' => $product->id, 'attribute_id' => $attribute->id]);
                        $spec->fill($typed + ['sort_order' => $spec->sort_order ?: (int) $attribute->sort_order])->save();
                    }

                    if ($status && $status !== $product->status) {
                        $this->products->changeStatus($product->refresh(), $status);
                    }

                    $isNew ? $created++ : $updated++;
                } catch (ValidationException $e) {
                    $errors[$line] = collect($e->errors())->flatten()->all();
                }
            }

            if ($errors || $dryRun) {
                DB::rollBack();
            } else {
                DB::commit();
                audit('product.imported', "Imported products from {$file->getClientOriginalName()}: {$created} created, {$updated} updated", null, [], [], [
                    'file' => $file->getClientOriginalName(), 'rows' => count($rows), 'created' => $created, 'updated' => $updated,
                ]);
            }
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return ['ok' => $errors === [], 'dry_run' => $dryRun, 'created' => $created, 'updated' => $updated, 'rows' => count($rows), 'errors' => $errors];
    }

    /** @return array<int, array<string, ?string>> spreadsheet row number => [header => value] */
    private function readRows(UploadedFile $file): array
    {
        Cell::setValueBinder(new StringValueBinder());   // CSV: keep "0123" and long part numbers as text

        try {
            // Uploaded temp files have no extension: choose the reader from the original name.
            $type = match (strtolower($file->getClientOriginalExtension())) {
                'csv', 'txt' => 'Csv',
                'xls'        => 'Xls',
                default      => 'Xlsx',
            };
            $book = IOFactory::createReader($type)->load($file->getRealPath());
        } catch (\Throwable) {
            throw ValidationException::withMessages(['file' => 'Could not read the file. Upload .xlsx, .xls or .csv.']);
        }

        $data    = $book->getSheet(0)->toArray(null, true, true, false);
        $headers = array_map(fn ($h) => strtolower(trim((string) $h)), array_shift($data) ?? []);
        // "spec:CODE" keeps the code's case-insensitive lookup; strip help text like "sku (required)".
        $headers = array_map(fn ($h) => str_starts_with($h, 'spec:') ? $h : preg_replace('/\s.*$/', '', $h), $headers);

        if (! in_array('sku', $headers, true) || ! in_array('name', $headers, true)) {
            throw ValidationException::withMessages(['file' => 'The first row must be the header row with at least "sku" and "name" (download the template).']);
        }

        $rows = [];
        foreach ($data as $i => $values) {
            $row = [];
            foreach ($headers as $c => $h) {
                if ($h !== '') {
                    $v = $values[$c] ?? null;
                    $row[$h] = $v === null ? null : trim((string) $v);
                }
            }
            if (array_filter($row, fn ($v) => $v !== null && $v !== '') !== []) {
                $rows[$i + 2] = $row; // +2: header row + 1-based
            }
        }

        return $rows;
    }

    private function rowData(array $row, array $lookups, Product $product): array
    {
        $code = fn (string $key) => filled($row[$key] ?? null) ? strtoupper(trim($row[$key])) : null;

        $input = [
            'sku'              => $code('sku'),
            'name'             => $row['name'] ?? null,
            'description'      => $row['description'] ?? null,
            'product_type'     => strtolower($row['product_type'] ?? '') ?: ($product->product_type ?? 'stock'),
            'category_code'    => $code('category_code'),
            'brand_code'       => $code('brand_code'),
            'genuineness'      => strtolower($row['genuineness'] ?? '') ?: null,
            'oem_number'       => $row['oem_number'] ?? null,
            'unit_code'        => $code('unit_code'),
            'tax_class_code'   => $code('tax_class_code'),
            'tracking'         => strtolower($row['tracking'] ?? '') ?: ($product->tracking ?? 'none'),
            'reorder_level'    => $row['reorder_level'] ?? null,
            'reorder_qty'      => $row['reorder_qty'] ?? null,
            'status'           => strtolower($row['status'] ?? '') ?: null,
            'effective_from'   => $row['effective_from'] ?? null,
            'effective_to'     => $row['effective_to'] ?? null,
            'source_reference' => $row['source_reference'] ?? null,
        ];

        $v = Validator::make($input, [
            'sku'              => ['required', 'regex:' . config('inventory.products.sku_pattern')],
            'name'             => ['required', 'string', 'max:190'],
            'description'      => ['nullable', 'string', 'max:5000'],
            'product_type'     => ['required', Rule::in(array_keys(Product::TYPES))],
            'category_code'    => ['required', Rule::in($lookups['category']->keys()->all())],
            'brand_code'       => ['nullable', Rule::in($lookups['brand']->keys()->all())],
            'genuineness'      => ['nullable', Rule::in(array_keys(Product::GENUINENESS))],
            'oem_number'       => ['nullable', 'string', 'max:60'],
            'unit_code'        => ['nullable', Rule::in($lookups['unit']->keys()->all())],
            'tax_class_code'   => ['nullable', Rule::in($lookups['tax']->keys()->all())],
            'tracking'         => ['required', Rule::in(array_keys(Product::TRACKING))],
            'reorder_level'    => ['nullable', 'numeric', 'min:0'],
            'reorder_qty'      => ['nullable', 'numeric', 'min:0'],
            'status'           => ['nullable', Rule::in(Product::MANUAL_STATUSES)],
            'effective_from'   => ['nullable', 'date'],
            'effective_to'     => ['nullable', 'date', 'after_or_equal:effective_from'],
            'source_reference' => ['nullable', 'string', 'max:190'],
        ], [
            'in' => 'The :attribute value is not recognised.',
        ]);
        $data = $v->validate();

        return [
            'sku'              => $data['sku'],
            'name'             => $data['name'],
            'description'      => $data['description'] ?? null,
            'product_type'     => $data['product_type'],
            'category_id'      => $lookups['category'][$data['category_code']],
            'brand_id'         => $data['brand_code'] ? $lookups['brand'][$data['brand_code']] : null,
            'genuineness'      => $data['genuineness'] ?? null,
            'oem_number'       => $data['oem_number'] ?? null,
            'base_unit_id'     => $data['unit_code'] ? $lookups['unit'][$data['unit_code']] : ($product->base_unit_id ?? null),
            'tax_class_id'     => $data['tax_class_code'] ? $lookups['tax'][$data['tax_class_code']] : ($product->tax_class_id ?? null),
            'tracking'         => $data['tracking'],
            'reorder_level'    => $data['reorder_level'] ?? null,
            'reorder_qty'      => $data['reorder_qty'] ?? null,
            'status'           => $data['status'] ?? null,
            'effective_from'   => $data['effective_from'] ?? null,
            'effective_to'     => $data['effective_to'] ?? null,
            'source'           => $product->exists ? $product->source : 'import',
            'source_reference' => $data['source_reference'] ?? null,
        ];
    }

    private function splitNumbers(?string $cell): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[;\n|]+/', (string) $cell)), fn ($n) => $n !== ''));
    }

    /* ============================ Helpers ============================ */

    private function sheetWithHeaders(Collection $attributes): array
    {
        // Every value is written as text: "8971234560" must not become 8.97E+9, "0123" must keep its zero.
        Cell::setValueBinder(new StringValueBinder());

        $book  = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Products');

        $headers = array_merge(array_keys(self::COLUMNS), $attributes->map(fn ($a) => 'spec:' . $a->code)->all());
        $sheet->fromArray([$headers], null, 'A1', true);

        return [$book, $sheet];
    }

    private function finish(Worksheet $sheet, int $columns): void
    {
        $last = Coordinate::stringFromColumnIndex($columns);
        $sheet->getStyle("A1:{$last}1")->getFont()->setBold(true);
        $sheet->freezePane('B2');
        // Text format keeps leading zeros and long part numbers intact when the file is edited.
        $sheet->getStyle("A1:{$last}" . ($sheet->getHighestRow() + 500))->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        for ($i = 1; $i <= $columns; $i++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setAutoSize(true);
        }
        $sheet->setAutoFilter("A1:{$last}1");
    }
}
