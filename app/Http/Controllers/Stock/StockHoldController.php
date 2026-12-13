<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Models\StockHold;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Stock\StockHoldService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** FR-12: stock on hold (quarantine) with owner, reason, review date and maker-checker release. */
class StockHoldController extends Controller
{
    public function __construct(private StockHoldService $holds) {}

    public function index(Request $request): View
    {
        $status = $request->input('status', 'open');

        return view('stock.holds.index', [
            'holds' => StockHold::with(['product:id,sku,name', 'warehouse:id,code,name', 'bin:id,code', 'owner', 'placer', 'requester', 'releaser'])
                ->when($status === 'open', fn ($q) => $q->whereIn('status', ['held', 'release_requested']))
                ->when($status !== 'open' && $status !== 'all', fn ($q) => $q->where('status', $status))
                ->latest('placed_at')->limit(1000)->get(),
            'status'     => $status,
            'warehouses' => Warehouse::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'users'      => User::where('is_active', true)->orderBy('first_name')->get()->mapWithKeys(fn ($u) => [$u->id => $u->name]),
            'canHold'    => Gate::allows('stock.hold'),
            'canRelease' => Gate::allows('stock.hold_release'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'product_id'   => ['required', Rule::exists('products', 'id')],
            'warehouse_id' => ['required', Rule::exists('warehouses', 'id')],
            'bin_id'       => ['nullable', Rule::exists('bins', 'id')],
            'lot'          => ['nullable', 'string', 'max:60'],
            'quantity'     => ['required', 'numeric', 'gt:0'],
            'reason'       => ['required', Rule::in(array_keys(StockHold::REASONS))],
            'note'         => ['required', 'string', 'max:500'],
            'review_by'    => ['required', 'date', 'after_or_equal:today'],
            'owner_id'     => ['required', Rule::exists('users', 'id')],
            'evidence'     => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp'],
        ]);
        $hold = $this->holds->place($d, $request->user(), $request->file('evidence'));

        return redirect()->route('stock-holds.index')->with('status', "{$hold->number}: stock moved to quarantine — it cannot be sold until released.");
    }

    public function requestRelease(Request $request, StockHold $hold): RedirectResponse
    {
        $d = $request->validate(['release_to' => ['required', Rule::in(array_keys(StockHold::RELEASE_TO))], 'release_note' => ['required', 'string', 'max:500']]);
        $this->holds->requestRelease($hold, $d['release_to'], $d['release_note'], $request->user());

        return back()->with('status', "{$hold->number}: release requested — another person must approve it.");
    }

    public function approve(Request $request, StockHold $hold): RedirectResponse
    {
        $d = $request->validate(['decision' => ['required', Rule::in(['approve', 'reject'])], 'note' => ['nullable', 'string', 'max:255', 'required_if:decision,reject']]);
        $this->holds->approve($hold, $d['decision'] === 'approve', $d['note'] ?? null, $request->user());

        return back()->with('status', "{$hold->number}: " . ($d['decision'] === 'approve' ? 'approved.' : 'release rejected — still on hold.'));
    }
}
