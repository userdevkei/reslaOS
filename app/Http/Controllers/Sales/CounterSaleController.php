<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\Sales\CounterSaleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** M008 counter sale: sell to a customer at the shop without a quotation. */
class CounterSaleController extends Controller
{
    public function __construct(private CounterSaleService $counter) {}

    public function create(Request $request): View
    {
        $warehouses = Warehouse::where('is_active', true)->with('branch:id,code,name')->orderBy('code')->get();
        $userBranches = $request->user()->roles->pluck('pivot.branch_id')->filter()->unique();
        $default = $warehouses->first(fn ($w) => $userBranches->contains($w->branch_id)) ?? $warehouses->first();

        return view('orders.counter', [
            'warehouses' => $warehouses->mapWithKeys(fn ($w) => [$w->id => "{$w->code} — {$w->name}"]),
            'defaultWarehouse' => old('warehouse_id', $request->query('warehouse', $default?->id)),
            'methods' => config('sales.counter.payment_methods'),
            'canCollect' => Gate::allows('orders.deliver'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'warehouse_id'       => ['required', Rule::exists('warehouses', 'id')->where('is_active', true)],
            'who'                => ['required', Rule::in(['walk_in', 'existing', 'new'])],
            'customer_id'        => ['nullable', Rule::exists('customers', 'id')],
            'new_name'           => ['nullable', 'string', 'max:150'],
            'new_phone'          => ['nullable', 'regex:/^\+?[0-9 ]{7,20}$/'],
            'new_email'          => ['nullable', 'email', 'max:150'],
            'new_kra_pin'        => ['nullable', 'regex:/^[A-Za-z][0-9]{9}[A-Za-z]$/'],
            'confirm_new'        => ['nullable', 'boolean'],
            'customer_reference' => ['nullable', 'string', 'max:60'],
            'lines'              => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.product_id' => ['nullable', 'string', 'size:12'],
            'lines.*.quantity'   => ['nullable', 'numeric', 'gt:0'],
            'lines.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'lines.*.discount_percent' => ['nullable', 'numeric', 'between:0,100'],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
            'payment_method'     => ['required', Rule::in(array_keys(config('sales.counter.payment_methods')))],
            'payment_reference'  => ['nullable', 'string', 'max:60'],
            'amount_tendered'    => ['nullable', 'numeric', 'min:0'],
            'collect_now'        => ['nullable', 'boolean'],
            'collected_by'       => ['nullable', 'string', 'max:120'],
            'delivery_address'   => ['nullable', 'string', 'max:255'],
            'notes'              => ['nullable', 'string', 'max:1000'],
        ], ['new_kra_pin.regex' => 'A KRA PIN is a letter, 9 digits and a letter.']);
        $data['collect_now'] = $request->boolean('collect_now');
        // Fields of the customer options not chosen are ignored (they stay in the form while hidden).
        if ($data['who'] !== 'existing') {
            $data['customer_id'] = null;
        } elseif (blank($data['customer_id'] ?? null)) {
            return back()->withInput()->withErrors(['customer_id' => 'Search for and choose the customer.']);
        }
        if ($data['who'] !== 'new') {
            $data['new_name'] = null;
        } elseif (blank($data['new_name'] ?? null) || blank($data['new_phone'] ?? null)) {
            return back()->withInput()->withErrors(['new_name' => 'Enter at least the name and phone number of the new customer.']);
        }

        $r = $this->counter->create($data, $request->user());
        $redirect = redirect()->route('orders.show', $r['order'])->with('status', $r['message']);

        return ! empty($r['delivery']) ? $redirect->with('open_pdf', route('orders.delivery', [$r['order'], $r['delivery']])) : $redirect;
    }

    /** Price and stock for one line (JSON for the form). */
    public function lookup(Request $request): JsonResponse
    {
        $d = $request->validate(['product_id' => ['required', 'string', 'size:12'], 'warehouse_id' => ['required', 'string', 'size:12'],
            'customer_id' => ['nullable', 'string', 'size:12'], 'quantity' => ['nullable', 'numeric', 'gt:0']]);
        $r = $this->counter->lookup(Product::with(['taxClass', 'baseUnit'])->findOrFail($d['product_id']), filled($d['customer_id'] ?? null) ? Customer::find($d['customer_id']) : null,
            Warehouse::findOrFail($d['warehouse_id']), (float) ($d['quantity'] ?? 1));
        if (! Gate::allows('pricing.view_cost')) {
            unset($r['cost']);
        }

        return response()->json($r);
    }
}
