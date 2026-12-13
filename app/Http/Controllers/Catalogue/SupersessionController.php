<?php

namespace App\Http\Controllers\Catalogue;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductSupersession;
use App\Services\Catalogue\SupersessionService;
use App\Support\DataTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** M038 Superseding chain: register of links, create, verify/reject (maker-checker), end. */
class SupersessionController extends Controller
{
    public function __construct(private SupersessionService $chain) {}

    public function index(): View
    {
        return view('supersessions.index', [
            'pendingCount' => ProductSupersession::where('status', 'pending')->count(),
            'types'        => ProductSupersession::TYPES,
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $query = ProductSupersession::query()->with(['oldProduct:id,sku,name,status', 'newProduct:id,sku,name,status', 'creator', 'verifier']);

        if (filled($status = $request->input('status'))) {
            $status === 'in_effect' ? $query->inEffect() : $query->where('status', $status);
        }
        if (filled($type = $request->input('type'))) {
            $query->where('type', $type);
        }

        $productSearch = fn (string $relation) => function (Builder $w, string $like) use ($relation) {
            $w->orWhereHas($relation, fn (Builder $p) => $p->where('sku', 'like', $like)->orWhere('name', 'like', $like)->orWhere('oem_number', 'like', $like));
        };

        return DataTable::respond($request, $query, [
            'old'       => ['search' => $productSearch('oldProduct')],
            'new'       => ['search' => $productSearch('newProduct')],
            'type'      => ['order' => 'type'],
            'effective' => ['order' => 'effective_from'],
            'status'    => ['order' => 'status'],
            'people'    => [],
        ], fn (ProductSupersession $l) => [
            'old'       => $this->productCell($l->oldProduct),
            'new'       => $this->productCell($l->newProduct) . ((float) $l->quantity_ratio !== 1.0 ? '<div class="muted small">× ' . e(rtrim(rtrim((string) $l->quantity_ratio, '0'), '.')) . ' per old part</div>' : ''),
            'type'      => e(ProductSupersession::TYPES[$l->type] ?? $l->type),
            'effective' => e($l->effective_from->format('d M Y')) . ($l->effective_to ? ' – ' . e($l->effective_to->format('d M Y')) : ''),
            'status'    => $l->statusBadge(),
            'people'    => '<div class="small">By ' . e($l->creator?->name ?? 'System') . '</div>'
                         . ($l->verifier ? '<div class="muted small">' . e(ucfirst($l->status)) . ' by ' . e($l->verifier->name) . '</div>' : ''),
            'actions'   => view('supersessions.partials.actions', ['link' => $l, 'canVerify' => Gate::allows('supersessions.verify'), 'canManage' => Gate::allows('supersessions.manage')])->render(),
        ], fn (Builder $q) => $q->orderByRaw("CASE status WHEN 'pending' THEN 0 WHEN 'verified' THEN 1 WHEN 'rejected' THEN 2 ELSE 3 END")->latest());
    }

    public function store(Request $request): RedirectResponse
    {
        // From a product page: "this product is replaced by X" or "this product replaces X".
        if ($request->filled(['product_id', 'other_product_id'])) {
            $replacedBy = $request->input('direction', 'replaced_by') === 'replaced_by';
            $request->merge([
                'old_product_id' => $replacedBy ? $request->input('product_id') : $request->input('other_product_id'),
                'new_product_id' => $replacedBy ? $request->input('other_product_id') : $request->input('product_id'),
            ]);
        }

        $data = $request->validate([
            'old_product_id' => ['required', Rule::exists('products', 'id')],
            'new_product_id' => ['required', Rule::exists('products', 'id'), 'different:old_product_id'],
            'type'           => ['required', Rule::in(array_keys(ProductSupersession::TYPES))],
            'quantity_ratio' => ['required', 'numeric', 'gt:0', 'max:1000'],
            'effective_from' => ['required', 'date'],
            'effective_to'   => ['nullable', 'date', 'after_or_equal:effective_from'],
            'reason'         => ['nullable', 'string', 'max:255'],
            'evidence'       => ['required', 'string', 'max:190'],
        ], [
            'evidence.required' => 'Give the OEM bulletin, catalogue page or other evidence for this change.',
        ], ['old_product_id' => 'old part', 'new_product_id' => 'replacement part']);

        $link = $this->chain->create($data, $request->user());

        return redirect()->route('products.show', [$request->input('product_id', $link->old_product_id), 'supersession'])
            ->with('status', $link->status === 'verified'
                ? "Link {$link->getAuditLabel()} saved and verified."
                : "Link {$link->getAuditLabel()} saved. It takes effect only after someone else verifies it.");
    }

    public function verify(Request $request, ProductSupersession $link): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:255']]);
        $this->chain->verify($link, $request->user(), $data['note'] ?? null);

        return back()->with('status', "Link {$link->getAuditLabel()} verified" . ($link->applied ? "; {$link->oldProduct->sku} is now superseded." : ($link->effective_from->isFuture() ? '; it applies on ' . $link->effective_from->format('d M Y') . '.' : '.')));
    }

    public function reject(Request $request, ProductSupersession $link): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:255']], ['note.required' => 'Say why the link is rejected.']);
        $this->chain->reject($link, $request->user(), $data['note']);

        return back()->with('status', "Link {$link->getAuditLabel()} rejected.");
    }

    public function end(Request $request, ProductSupersession $link): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:255']]);
        $this->chain->end($link, $request->user(), $data['note'] ?? null);

        return back()->with('status', "Link {$link->getAuditLabel()} ended.");
    }

    private function productCell(?Product $p): string
    {
        if (! $p) {
            return '<span class="muted">—</span>';
        }

        return '<a href="' . route('products.show', [$p, 'supersession']) . '" class="sku-link">' . e($p->sku) . '</a> ' . $p->statusBadge()
            . '<div class="muted small">' . e($p->name) . '</div>';
    }
}
