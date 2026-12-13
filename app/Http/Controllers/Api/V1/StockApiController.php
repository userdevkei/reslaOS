<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockReservation;
use App\Models\Warehouse;
use App\Services\Catalogue\SupersessionService;
use App\Services\Stock\StockService;
use App\Support\ApiError;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Step 8 — stock for channels (website, POS, partner portals).
 *   GET  /stock/availability?sku=&warehouse=       stock:read
 *   POST /stock/reservations                       stock:reserve   (Idempotency-Key required)
 *   GET  /stock/reservations/{number}              stock:reserve
 *   POST /stock/reservations/{number}/release      stock:reserve   (Idempotency-Key required)
 *   POST /stock/reservations/{number}/issue        stock:issue     (Idempotency-Key required)
 * A client only sees and changes its own reservations.
 */
class StockApiController extends Controller
{
    public function __construct(private StockService $stock) {}

    public function availability(Request $request, SupersessionService $chain): JsonResponse
    {
        $data = $request->validate([
            'sku'       => ['required', 'string', 'max:40'],
            'warehouse' => ['nullable', 'string', 'max:20'],
        ]);

        $product = Product::where('sku', strtoupper($data['sku']))->first();
        if (! $product) {
            return ApiError::response('not_found', 'Product not found.', 404);
        }
        $warehouse = null;
        if (filled($data['warehouse'] ?? null) && ! $warehouse = Warehouse::where('code', strtoupper($data['warehouse']))->first()) {
            return ApiError::response('not_found', 'Warehouse not found.', 404);
        }

        $rows = $this->stock->availability($product, $warehouse?->id);
        $s    = $chain->suggestion($product);

        return response()->json(['data' => [
            'sku'        => $product->sku,
            'name'       => $product->name,
            'status'     => $product->status,
            'unit'       => $product->baseUnit?->code,
            'sellable'   => $product->isSellable(),
            'sell'       => $s['sell'] && ! $s['sell']->is($product) ? ['sku' => $s['sell']->sku, 'name' => $s['sell']->name, 'reason' => $s['reason']] : null,
            'available_total' => round($rows->sum('available'), 4),
            'warehouses' => $rows->values()->map(fn ($r) => [
                'code'      => $r['warehouse']->code,
                'name'      => $r['warehouse']->name,
                'branch'    => $r['warehouse']->branch?->code,
                'available' => $r['available'],
                'reserved'  => $r['states']['reserved'] ?? 0,
                'in_transit' => $r['states']['in_transit'] ?? 0,
            ]),
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'sku'              => ['required', 'string', 'max:40'],
            'warehouse'        => ['required', 'string', 'max:20'],
            'quantity'         => ['required', 'numeric', 'gt:0', 'max:100000'],
            'source_reference' => ['required', 'string', 'max:60'],
            'customer_name'    => ['nullable', 'string', 'max:190'],
            'expires_in_hours' => ['nullable', 'integer', 'between:1,720'],
            'notes'            => ['nullable', 'string', 'max:255'],
        ]);

        $product   = Product::where('sku', strtoupper($data['sku']))->first();
        $warehouse = Warehouse::where('code', strtoupper($data['warehouse']))->where('is_active', true)->first();
        if (! $product || ! $warehouse) {
            return ApiError::response('not_found', $product ? 'Warehouse not found.' : 'Product not found.', 404);
        }

        $client = $request->attributes->get('api_client');
        $r = $this->stock->reserve($product, $warehouse, (float) $data['quantity'], [
            'source_type'      => 'api',
            'source_reference' => $data['source_reference'],
            'customer_name'    => $data['customer_name'] ?? null,
            'notes'            => $data['notes'] ?? null,
            'api_client_id'    => $client?->id,
        ] + (isset($data['expires_in_hours']) ? ['expires_at' => Carbon::now()->addHours((int) $data['expires_in_hours'])] : []));

        return response()->json(['data' => $this->present($r->fresh(['product', 'warehouse']))], 201);
    }

    public function show(Request $request, string $number): JsonResponse
    {
        return ($r = $this->find($request, $number)) instanceof JsonResponse ? $r : response()->json(['data' => $this->present($r)]);
    }

    public function release(Request $request, string $number): JsonResponse
    {
        $r = $this->find($request, $number);
        if ($r instanceof JsonResponse) {
            return $r;
        }
        $data = $request->validate(['quantity' => ['nullable', 'numeric', 'gt:0']]);
        $r = $this->stock->release($r, isset($data['quantity']) ? (float) $data['quantity'] : null);

        return response()->json(['data' => $this->present($r->fresh(['product', 'warehouse']))]);
    }

    public function issue(Request $request, string $number): JsonResponse
    {
        $r = $this->find($request, $number);
        if ($r instanceof JsonResponse) {
            return $r;
        }
        $data = $request->validate(['quantity' => ['required', 'numeric', 'gt:0'], 'reference' => ['required', 'string', 'max:60']]);
        $r = $this->stock->issue($r, (float) $data['quantity'], $data['reference'], null, 'sale');

        return response()->json(['data' => $this->present($r->fresh(['product', 'warehouse']))]);
    }

    private function find(Request $request, string $number): StockReservation|JsonResponse
    {
        $client = $request->attributes->get('api_client');
        $r = StockReservation::with(['product', 'warehouse'])->where('number', strtoupper($number))
            ->where('api_client_id', $client?->id)->first();

        return $r ?? ApiError::response('not_found', 'Reservation not found.', 404);
    }

    private function present(StockReservation $r): array
    {
        return [
            'number'            => $r->number,
            'status'            => $r->status,
            'sku'               => $r->product?->sku,
            'warehouse'         => $r->warehouse?->code,
            'quantity'          => (float) $r->quantity,
            'quantity_open'     => $r->open(),
            'quantity_issued'   => (float) $r->quantity_issued,
            'quantity_released' => (float) $r->quantity_released,
            'source_reference'  => $r->source_reference,
            'customer_name'     => $r->customer_name,
            'expires_at'        => $r->expires_at?->toIso8601String(),
            'created_at'        => $r->created_at?->toIso8601String(),
        ];
    }
}
