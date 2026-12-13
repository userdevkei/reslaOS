<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Models\Bin;
use App\Models\Category;
use App\Models\StockDocument;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\Stock\StockDocumentService;
use App\Support\DataTable;
use App\Support\Pdf;
use Illuminate\Http\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Stock operations: receipts (GRN), transfers, adjustments, counts, issues, opening stock. */
class StockDocumentController extends Controller
{
    public function __construct(private StockDocumentService $documents) {}

    /** Operations hub: first type the user can work with. */
    public function hub(Request $request): RedirectResponse
    {
        foreach (array_keys(config('stock_documents.types')) as $type) {
            if ($this->canSee($type)) {
                return redirect()->route('stock.documents.index', $type);
            }
        }
        abort(403);
    }

    public function index(string $type): View
    {
        $cfg = $this->type($type);

        return view('stock.documents.index', [
            'type'     => $type,
            'cfg'      => $cfg,
            'types'    => $this->visibleTypes(),
            'canCreate' => Gate::allows($cfg['permissions']['create']) && ($type !== 'opening' || config('inventory.opening_stock_enabled')),
            'awaiting' => StockDocument::where('type', $type)->whereIn('status', ['submitted', 'dispatched'])->count(),
            'warehouses' => Warehouse::orderBy('code')->pluck('name', 'id'),
        ]);
    }

    public function data(Request $request, string $type): JsonResponse
    {
        $this->type($type);
        $query = StockDocument::query()->where('type', $type)->with(['warehouse:id,code,name', 'toWarehouse:id,code,name', 'supplier:id,name', 'purchaseOrder:id,number', 'creator']);

        if (filled($s = $request->input('status'))) {
            $s === 'open' ? $query->whereNotIn('status', ['posted', 'received', 'cancelled']) : $query->where('status', $s);
        }
        if (filled($w = $request->input('warehouse'))) {
            $query->where(fn ($q) => $q->where('warehouse_id', $w)->orWhere('to_warehouse_id', $w));
        }

        return DataTable::respond($request, $query, [
            'number'    => ['search' => ['number', 'reference'], 'order' => 'number'],
            'date'      => ['order' => 'document_date'],
            'where'     => ['search' => fn (Builder $w, string $like) => $w->orWhereHas('warehouse', fn ($q) => $q->where('code', 'like', $like)->orWhere('name', 'like', $like))
                                                                              ->orWhereHas('supplier', fn ($q) => $q->where('name', 'like', $like))],
            'value'     => ['order' => 'value'],
            'status'    => ['order' => 'status'],
            'by'        => [],
        ], fn (StockDocument $d) => [
            'number' => '<a href="' . route('stock.documents.show', $d) . '" class="sku-link">' . e($d->number) . '</a>'
                      . ($d->reference ? '<div class="muted small">' . e($d->reference) . '</div>' : ''),
            'date'   => e($d->document_date->format('d M Y')),
            'where'  => match ($d->type) {
                'transfer' => e($d->warehouse?->code) . ' → ' . e($d->toWarehouse?->code),
                'receipt'  => e($d->supplier?->name ?? '—') . '<div class="muted small">into ' . e($d->warehouse?->code) . ($d->purchaseOrder ? ' · ' . e($d->purchaseOrder->number) : ' · no LPO') . '</div>',
                default    => e($d->warehouse?->code . ' — ' . $d->warehouse?->name) . ($d->reason ? '<div class="muted small">' . e(config("inventory.adjustment_reasons.{$d->reason}") ?? config("inventory.issue_reasons.{$d->reason}") ?? $d->reason) . '</div>' : ''),
            },
            'value'  => in_array($d->status, ['posted', 'submitted'], true) ? number_format((float) $d->value, 2) : '<span class="muted">—</span>',
            'status' => $d->statusBadge(),
            'by'     => e($d->creator?->name ?? '—'),
            'actions' => '<div class="actions">'
                . ($d->status !== 'draft' && $this->documents->canApprove($d, $request->user())
                    ? '<form method="POST" action="' . route('stock.documents.action', [$d, 'approve']) . '" data-confirm="Approve and post ' . e($d->number) . '? Stock changes immediately." data-confirm-button="Approve" data-confirm-tone="primary">'
                      . csrf_field() . '<button type="submit" class="btn btn-primary btn-sm">Approve</button></form>'
                    : '')
                . '<a href="' . route('stock.documents.show', $d) . '" class="btn btn-secondary btn-sm">Open</a>'
                . '<a href="' . route('stock.documents.print', $d) . '" target="_blank" rel="noopener" class="btn btn-ghost btn-sm" title="Open PDF">PDF</a>'
                . '</div>',
        ], fn (Builder $q) => $q->orderByDesc('document_date')->orderByDesc('number'));
    }

    public function create(string $type): View
    {
        $cfg = $this->type($type);
        Gate::authorize($cfg['permissions']['create']);

        return view('stock.documents.create', [
            'type' => $type, 'cfg' => $cfg, 'types' => $this->visibleTypes(),
            'warehouses' => Warehouse::with('branch:id,code')->where('is_active', true)->orderBy('code')->get(),
            'suppliers'  => Supplier::usable()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request, string $type): RedirectResponse
    {
        $cfg = $this->type($type);
        Gate::authorize($cfg['permissions']['create']);

        $header = $request->validate([
            'warehouse_id'    => ['required', Rule::exists('warehouses', 'id')],
            'to_warehouse_id' => [$type === 'transfer' ? 'required' : 'nullable', Rule::exists('warehouses', 'id'), 'different:warehouse_id'],
            'supplier_id'     => [$type === 'receipt' ? 'required' : 'nullable', Rule::exists('suppliers', 'id')],
            'document_date'   => ['required', 'date', 'before_or_equal:today'],
            'reference'       => ['nullable', 'string', 'max:60'],
            'reason'          => ['nullable', 'string', 'max:40'],
            'notes'           => ['nullable', 'string', 'max:2000'],
            'blind'           => ['nullable', 'boolean'],
        ], [], ['warehouse_id' => 'warehouse', 'to_warehouse_id' => 'destination', 'supplier_id' => 'supplier']);

        $doc = $this->documents->create($type, $header, $request->user());

        return redirect()->route('stock.documents.show', $doc)->with('status', "{$doc->number} created." . ($type === 'count' ? ' Choose what to count and start counting.' : ' Add the lines.'));
    }

    public function show(StockDocument $document): View
    {
        $this->canSeeOrFail($document->type);
        $document->load(['warehouse.branch', 'toWarehouse.branch', 'supplier', 'purchaseOrder', 'creator', 'submitter', 'approver', 'poster', 'receiver',
                         'lines.product.baseUnit', 'lines.bin', 'lines.toBin', 'lines.poLine']);
        $cfg = $document->typeConfig();

        return view('stock.documents.show', [
            'doc'        => $document,
            'cfg'        => $cfg,
            'types'      => $this->visibleTypes(),
            'canCreate'  => Gate::allows($cfg['permissions']['create']),
            'canApprove' => isset($cfg['permissions']['approve']) && Gate::allows($cfg['permissions']['approve']),
            'canApproveNow' => $this->documents->canApprove($document, request()->user()),
            'canReceive' => isset($cfg['permissions']['receive']) && Gate::allows($cfg['permissions']['receive']),
            'bins'       => Bin::where('warehouse_id', $document->warehouse_id)->where('is_active', true)->orderBy('code')->pluck('code', 'id'),
            'toBins'     => $document->to_warehouse_id ? Bin::where('warehouse_id', $document->to_warehouse_id)->where('is_active', true)->orderBy('code')->pluck('code', 'id') : collect(),
            'categories' => Category::where('is_active', true)->orderBy('path')->pluck('path', 'id'),
            'estimate'   => in_array($document->type, ['adjustment', 'count'], true) && $document->isEditable() ? $this->documents->estimateValue($document) : null,
            'moves'      => in_array($document->status, ['posted', 'dispatched', 'received', 'short'], true)
                ? \App\Models\StockMove::with(['product:id,sku,name', 'warehouse:id,code', 'bin:id,code'])->where('source_type', 'stock_document')->where('source_id', $document->id)->orderBy('seq')->get()
                : collect(),
        ]);
    }

    public function updateLines(Request $request, StockDocument $document): RedirectResponse
    {
        $this->authorizeCreate($document);

        if ($document->type === 'count') {
            $data = $request->validate([
                'counted'   => ['nullable', 'array'],
                'found'     => ['nullable', 'array', 'max:200'],
            ]);
            $this->documents->saveCounts($document, $data['counted'] ?? [], $data['found'] ?? [], $request->user());
        } else {
            $data = $request->validate([
                'lines' => ['nullable', 'array', 'max:500'],
                'header_reason'    => ['nullable', 'string', 'max:40'],
                'header_reference' => ['nullable', 'string', 'max:60'],
            ]);
            if ($request->has('header_reason') || $request->has('header_reference')) {
                $document->forceFill(['reason' => $data['header_reason'] ?? $document->reason, 'reference' => $data['header_reference'] ?? $document->reference])->save();
            }
            $this->documents->saveLines($document, $data['lines'] ?? [], $request->user());
        }

        $next = $request->input('then');
        if ($next && in_array($next, ['submit', 'post', 'dispatch', 'approve'], true)) {
            return $this->action($request, $document->refresh(), $next);
        }

        return redirect()->route('stock.documents.show', $document)->with('status', 'Saved.');
    }

    public function action(Request $request, StockDocument $document, string $action): RedirectResponse
    {
        $cfg  = $document->typeConfig();
        $user = $request->user();

        switch ($action) {
            case 'start':
                $this->authorizeCreate($document);
                $f = $request->validate(['category_id' => ['nullable', Rule::exists('categories', 'id')], 'bin_id' => ['nullable', Rule::exists('bins', 'id')], 'include_zero' => ['nullable', 'boolean']]);
                $n = $this->documents->startCount($document, $f, $user);
                return redirect()->route('stock.documents.show', $document)->with('status', "Counting started: {$n} lines frozen. Enter what is physically on the shelf.");
            case 'submit':
                $this->authorizeCreate($document);
                $this->documents->submit($document, $user);
                return redirect()->route('stock.documents.show', $document)->with('status', $document->refresh()->status === 'posted'
                    ? "{$document->number} approved and posted (super admin: no second approval needed)."
                    : "{$document->number} submitted for approval.");
            case 'approve':
                Gate::authorize($cfg['permissions']['approve'] ?? 'never');
                $this->documents->approve($document, $user);
                return redirect()->route('stock.documents.show', $document)->with('status', "{$document->number} approved and posted to the stock ledger.");
            case 'reject':
                Gate::authorize($cfg['permissions']['approve'] ?? 'never');
                $note = $request->validate(['note' => ['required', 'string', 'max:200']], ['note.required' => 'Say why it is returned.'])['note'];
                $this->documents->reject($document, $user, $note);
                return redirect()->route('stock.documents.show', $document)->with('status', "{$document->number} returned.");
            case 'post':
                $this->authorizeCreate($document);
                $this->documents->post($document, $user, $request->boolean('close_order'));
                $po = $document->purchaseOrder()->first();
                return redirect()->route('stock.documents.show', $document)->with('status', "{$document->number} posted to the stock ledger."
                    . ($po ? ' ' . $po->number . ' is now ' . strtolower(\App\Models\PurchaseOrder::STATUSES[$po->status][0]) . '.' : ''));
            case 'dispatch':
                $this->authorizeCreate($document);
                $this->documents->dispatch($document, $user);
                return redirect()->route('stock.documents.show', $document)->with('status', "{$document->number} dispatched — stock is now in transit to {$document->toWarehouse->code}.");
            case 'receive':
                Gate::authorize($cfg['permissions']['receive'] ?? 'never');
                $received = $request->validate(['received' => ['nullable', 'array'], 'received.*' => ['nullable', 'numeric', 'min:0']])['received'] ?? [];
                $this->documents->receiveTransfer($document, $received, $user);
                $document->refresh();
                return redirect()->route('stock.documents.show', $document)->with($document->status === 'short' ? 'error' : 'status',
                    $document->status === 'short' ? "{$document->number} received SHORT. The missing quantity stays in transit until found or written off (adjustment, reason \"Transfer shortage\")." : "{$document->number} received in full.");
            case 'cancel':
                $this->authorizeCreate($document);
                $reason = $request->validate(['reason' => ['required', 'string', 'max:255']], ['reason.required' => 'Give a reason.'])['reason'];
                $this->documents->cancel($document, $user, $reason);
                return redirect()->route('stock.documents.show', $document)->with('status', "{$document->number} cancelled.");
        }

        abort(404);
    }

    /** Document as PDF (mPDF), opened inline in a new tab. Unposted documents carry their status as a watermark. */
    public function print(StockDocument $document): Response
    {
        $this->canSeeOrFail($document->type);
        $document->load(['warehouse.branch', 'toWarehouse.branch', 'supplier', 'purchaseOrder', 'creator', 'approver', 'poster', 'receiver', 'lines.product.baseUnit', 'lines.bin', 'lines.toBin']);
        $final = in_array($document->status, ['posted', 'received', 'short', 'dispatched'], true);

        return Pdf::stream('stock.documents.pdf', ['doc' => $document, 'cfg' => $document->typeConfig()], $document->number . '.pdf', [
            'title'     => $document->typeLabel() . ' ' . $document->number,
            'watermark' => $final ? null : strtoupper(StockDocument::STATUSES[$document->status][0] ?? $document->status),
        ]);
    }

    /* ------------------------------------------------------------------ */

    private function type(string $type): array
    {
        $cfg = config("stock_documents.types.{$type}");
        abort_unless($cfg, 404);
        $this->canSeeOrFail($type);

        return $cfg;
    }

    private function canSee(string $type): bool
    {
        $perms = config("stock_documents.types.{$type}.permissions", []);

        return Gate::any(array_merge(['stock.view'], array_values($perms)));
    }

    private function canSeeOrFail(string $type): void
    {
        abort_unless($this->canSee($type), 403);
    }

    private function authorizeCreate(StockDocument $doc): void
    {
        Gate::authorize($doc->typeConfig()['permissions']['create']);
    }

    private function visibleTypes(): array
    {
        return array_filter(config('stock_documents.types'), fn ($cfg, $type) => $this->canSee($type), ARRAY_FILTER_USE_BOTH);
    }
}
