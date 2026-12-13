<?php

namespace App\Services\Stock;

use App\Models\Bin;
use App\Models\Product;
use App\Models\StockDocument;
use App\Models\User;
use App\Support\SheetReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * Excel templates for opening stock and stock adjustments.
 * The template lists every active stock product (for adjustments: with today's quantity per bin/lot/status in the
 * document's warehouse). Filled rows are loaded into the DRAFT document as lines — they post only after the normal
 * submit → approve → post flow, so the upload itself never moves stock.
 */
class StockSheetService
{
    public const OPENING = ['sku', 'name', 'unit', 'tracking', 'bin_code', 'lot', 'quantity', 'unit_cost', 'notes'];
    public const ADJUST  = ['sku', 'name', 'unit', 'bin_code', 'lot', 'state', 'current_qty', 'new_qty', 'adjust_by', 'notes'];

    public function __construct(private StockDocumentService $documents) {}

    /** @param ?string $prefillBinId bin code written into every opening row (still editable via the drop-down) */
    public function template(StockDocument $doc, ?string $prefillBinId = null): Spreadsheet
    {
        $this->assertType($doc);
        $warehouse = $doc->warehouse;
        $products  = Product::with('baseUnit:id,code')->where('status', 'active')->where('product_type', '!=', 'service')->orderBy('sku')
            ->get(['id', 'sku', 'name', 'base_unit_id', 'tracking']);
        $bins = Bin::where('warehouse_id', $warehouse->id)->where('is_active', true)->orderBy('code')->pluck('code', 'id');

        if ($doc->type === 'opening') {
            $headers = self::OPENING;
            if ($warehouse->uses_bins) {
                $headers[4] = 'bin_code (required)';
            }
            [$book, $sheet] = SheetReader::book('Opening stock', $headers, [0, 4, 5]);
            $costs = DB::table('product_costs')->pluck('last_cost', 'product_id');
            $prefill = $prefillBinId ? ($bins[$prefillBinId] ?? null) : null;
            $rows = $products->map(fn ($p) => [$p->sku, $p->name, $p->baseUnit?->code, $p->tracking, $prefill, null, null,
                isset($costs[$p->id]) && (float) $costs[$p->id] > 0 ? (string) (float) $costs[$p->id] : null, null])->all();
            $sheet->fromArray($rows, null, 'A2', true);
            SheetReader::finish($sheet, count(self::OPENING), [4, 5, 6, 7, 8]);
            SheetReader::dropdown($book, $sheet, 'E', count($rows) + 200, $bins->values()->all(), 'Bins');
            SheetReader::reference($book, [
                "Opening stock — {$warehouse->code} {$warehouse->name} ({$doc->number})" => [
                    ['quantity', 'Units on hand at go-live (base unit). Leave blank to skip the product.'],
                    ['unit_cost', 'KES per unit, excl. VAT (prefilled with the last known cost where there is one).'],
                    ['bin_code', $warehouse->uses_bins ? 'Required — this warehouse tracks bins (pick from the drop-down). Or leave blank and choose a default bin when uploading.' : 'Leave blank (this warehouse does not use bins).'],
                    ['lot', 'tracking = batch: the batch number (or leave blank and give a default batch when uploading). tracking = serial: serial numbers separated by commas, one per unit.'],
                    ['Rows', 'Only rows with a quantity are loaded. Do not change the sku column. You can delete rows you do not need.'],
                    ['After upload', 'The lines go into the draft. Check them, then Submit — a second person approves and it posts.'],
                ],
                'Bins' => $bins->values()->map(fn ($c) => [$c])->all(),
            ]);

            return $book;
        }

        // Adjustment: one row per existing slot (bin / lot / status) with a quantity, plus one empty row per product without stock.
        [$book, $sheet] = SheetReader::book('Adjustment', self::ADJUST, [0, 3, 4]);
        $balances = DB::table('stock_balances')->where('warehouse_id', $warehouse->id)->where('quantity', '!=', 0)
            ->whereNotIn('state', ['reserved', 'in_transit'])->get()->groupBy('product_id');
        $rows = [];
        foreach ($products as $p) {
            $slots = $balances->get($p->id, collect());
            if ($slots->isEmpty()) {
                $rows[] = [$p->sku, $p->name, $p->baseUnit?->code, null, null, 'available', '0', null, null, null];
                continue;
            }
            foreach ($slots as $s) {
                $rows[] = [$p->sku, $p->name, $p->baseUnit?->code, $s->bin_id ? ($bins[$s->bin_id] ?? null) : null, $s->lot !== '' ? $s->lot : null,
                           $s->state, Qty::show($s->quantity), null, null, null];
            }
        }
        $sheet->fromArray($rows, null, 'A2', true);
        SheetReader::finish($sheet, count(self::ADJUST), [7, 8, 9]);
        SheetReader::dropdown($book, $sheet, 'D', count($rows) + 200, $bins->values()->all(), 'Bins');
        SheetReader::dropdown($book, $sheet, 'F', count($rows) + 200, array_keys(collect(config('inventory.stock_states'))->except(['reserved', 'in_transit'])->all()), 'States');
        SheetReader::reference($book, [
            "Stock adjustment — {$warehouse->code} {$warehouse->name} ({$doc->number})" => [
                ['current_qty', 'What the system holds now in that bin / lot / status (for reference; recalculated on upload).'],
                ['new_qty', 'The correct quantity — the difference to the system quantity at upload time is adjusted.'],
                ['adjust_by', 'Or the change itself: +5 adds, -3 removes. Used instead of new_qty when both are filled.'],
                ['state', 'available | quarantine | damaged | expired … (reserved and in-transit stock cannot be adjusted).'],
                ['Rows', 'Rows with no new_qty / adjust_by, or no difference, are ignored. Add rows for other bins/lots if needed.'],
                ['Reason', 'Set the reason on the document. After upload: Submit — someone else approves within their limit, then it posts.'],
            ],
            'Statuses' => collect(config('inventory.stock_states'))->except(['reserved', 'in_transit'])->map(fn ($l, $k) => [$k, $l])->values()->all(),
            'Bins'     => $bins->values()->map(fn ($c) => [$c])->all(),
        ]);

        return $book;
    }

    /** @return array{lines: int, skipped: int} */
    /** @param array{bin_id?:?string, lot?:?string} $defaults used for rows without a bin_code / lot */
    public function import(StockDocument $doc, UploadedFile $file, bool $append, User $by, array $defaults = []): array
    {
        $this->assertType($doc);
        if ($doc->status !== 'draft') {
            throw ValidationException::withMessages(['file' => 'Lines can only be uploaded while the document is a draft.']);
        }
        $required = $doc->type === 'opening' ? ['sku', 'quantity', 'unit_cost'] : ['sku'];
        $rows = SheetReader::rows($file, $required, (int) config('inventory.products.import_max_rows', 5000));

        $products = Product::whereIn('sku', collect($rows)->pluck('sku')->filter()->map(fn ($s) => strtoupper($s))->unique())->get(['id', 'sku'])->keyBy(fn ($p) => strtoupper($p->sku));
        $bins     = Bin::where('warehouse_id', $doc->warehouse_id)->get(['id', 'code'])->keyBy(fn ($b) => strtoupper($b->code));
        $states   = array_keys(config('inventory.stock_states'));
        $defaultBin = filled($defaults['bin_id'] ?? null) ? Bin::where('warehouse_id', $doc->warehouse_id)->find($defaults['bin_id']) : null;
        $defaultLot = filled($defaults['lot'] ?? null) ? mb_substr(trim($defaults['lot']), 0, 60) : null;
        $tracking   = Product::whereIn('id', $products->pluck('id'))->pluck('tracking', 'id');

        $lines = [];
        $rowOf = [];   // line index → Excel row
        $errors = [];
        $skipped = 0;

        foreach ($rows as $r => $row) {
            $sku = strtoupper((string) ($row['sku'] ?? ''));
            $product = $products->get($sku);
            $bin = filled($row['bin_code'] ?? null) ? $bins->get(strtoupper($row['bin_code'])) : $defaultBin;
            $rowLot = filled($row['lot'] ?? null) ? trim($row['lot']) : ($product && ($tracking[$product->id] ?? 'none') === 'batch' ? $defaultLot : null);

            if ($doc->type === 'opening') {
                $qty = SheetReader::number($row['quantity'] ?? null);
                if ($qty === null || $qty == 0) {
                    $skipped++;
                    continue;
                }
                $cost = SheetReader::number($row['unit_cost'] ?? null);
                $msg = match (true) {
                    ! $product => "SKU \"{$row['sku']}\" not found",
                    $qty === false || $qty < 0 => 'quantity must be a positive number',
                    $cost === false || $cost === null => 'unit_cost is required (KES excl. VAT)',
                    filled($row['bin_code'] ?? null) && ! $bin => "bin \"{$row['bin_code']}\" not in {$doc->warehouse->code}",
                    default => null,
                };
                if ($msg) {
                    $errors[] = "Row {$r}: {$msg}.";
                    continue;
                }
                $rowOf[count($lines)] = $r;
                $lines[] = ['product_id' => $product->id, 'bin_id' => $bin?->id, 'lot' => $rowLot, 'quantity' => $qty, 'unit_cost' => $cost, 'notes' => $row['notes'] ?? null];
                continue;
            }

            // Adjustment
            $by_ = SheetReader::number($row['adjust_by'] ?? null);
            $new = SheetReader::number($row['new_qty'] ?? null);
            if ($by_ === null && $new === null) {
                $skipped++;
                continue;
            }
            $state = strtolower($row['state'] ?? 'available') ?: 'available';
            $msg = match (true) {
                ! $product => "SKU \"{$row['sku']}\" not found",
                $by_ === false => 'adjust_by must be a number (e.g. 5 or -3)',
                $by_ === null && ($new === false || $new < 0) => 'new_qty must be zero or more',
                ! in_array($state, $states, true) || in_array($state, ['reserved', 'in_transit'], true) => "state \"{$state}\" cannot be adjusted",
                filled($row['bin_code'] ?? null) && ! $bin => "bin \"{$row['bin_code']}\" not in {$doc->warehouse->code}",
                default => null,
            };
            if ($msg) {
                $errors[] = "Row {$r}: {$msg}.";
                continue;
            }
            $lot = $rowLot;
            $delta = $by_ !== null ? $by_ : round($new - $this->current($doc, $product->id, $bin?->id, $lot, $state), 4);
            if (abs($delta) < 0.00005) {
                $skipped++;
                continue;
            }
            $rowOf[count($lines)] = $r;
            $lines[] = ['product_id' => $product->id, 'bin_id' => $bin?->id, 'lot' => $lot, 'mode' => $delta > 0 ? 'increase' : 'decrease',
                        'state' => $state, 'quantity' => abs($delta), 'notes' => $row['notes'] ?? ($by_ === null ? 'Set to ' . Qty::show($new) : null)];
        }

        if ($errors) {
            throw ValidationException::withMessages(['file' => array_slice($errors, 0, 50)]);
        }
        if (! $lines) {
            throw ValidationException::withMessages(['file' => 'Nothing to load — fill in ' . ($doc->type === 'opening' ? 'quantity and unit_cost' : 'new_qty or adjust_by') . ' on at least one row.']);
        }

        $offset = 0;
        if ($append) {
            $existing = $doc->lines()->get()->map(fn ($l) => [
                'product_id' => $l->product_id, 'bin_id' => $l->bin_id, 'lot' => $l->lot, 'unit_cost' => $l->unit_cost, 'notes' => $l->notes,
                'quantity' => abs((float) $l->quantity), 'state' => $l->state, 'from_state' => $l->from_state,
                'mode' => $l->from_state ? 'status' : ((float) $l->quantity < 0 ? 'decrease' : 'increase'),
            ])->all();
            $offset = count($existing);
            $lines  = array_merge($existing, $lines);
        }

        try {
            $this->documents->saveLines($doc, $lines, $by);
        } catch (ValidationException $e) {
            // "lines.12.quantity" → the Excel row it came from.
            $mapped = [];
            foreach ($e->errors() as $key => $messages) {
                $i = preg_match('/^lines\.(\d+)\./', $key, $m) ? (int) $m[1] - $offset : null;
                $where = $i !== null && $i >= 0 && isset($rowOf[$i]) ? "Row {$rowOf[$i]}" : ($i !== null && $i < 0 ? 'Existing line ' . ($i + $offset + 1) : 'File');
                $mapped[] = $where . ': ' . preg_replace('/^Line \d+: /', '', $messages[0]);
            }
            throw ValidationException::withMessages(['file' => array_slice($mapped, 0, 50)]);
        }

        audit('updated', "{$doc->number}: " . (count($lines) - $offset) . " line(s) uploaded from {$file->getClientOriginalName()}", $doc, [], [], ['skipped' => $skipped, 'append' => $append]);

        return ['lines' => count($lines) - $offset, 'skipped' => $skipped];
    }

    private function current(StockDocument $doc, string $productId, ?string $binId, ?string $lot, string $state): float
    {
        return round((float) DB::table('stock_balances')->where([
            'product_id' => $productId, 'warehouse_id' => $doc->warehouse_id, 'bin_key' => $binId ?? '', 'lot' => $lot ?? '', 'state' => $state,
        ])->sum('quantity'), 4);
    }

    private function assertType(StockDocument $doc): void
    {
        if (! in_array($doc->type, ['opening', 'adjustment'], true)) {
            throw ValidationException::withMessages(['file' => 'Upload is available for opening stock and adjustments.']);
        }
    }
}
