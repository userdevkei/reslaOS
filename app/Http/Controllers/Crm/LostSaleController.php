<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\LostSale;
use App\Models\VehicleModel;
use App\Services\Crm\LostSaleService;
use App\Support\DataTable;
use App\Support\SimpleSheet;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** M027 lost-sale capture and demand report. */
class LostSaleController extends Controller
{
    public function __construct(private LostSaleService $lost) {}

    public function index(): View
    {
        return view('lost-sales.index', $this->options() + [
            'week' => LostSale::where('occurred_at', '>=', now()->startOfWeek())->selectRaw('COUNT(*) as n, SUM(estimated_value) as v')->first(),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $query = LostSale::query()->with(['product:id,sku,name', 'customer:id,name', 'branch:id,code', 'capturer:id,first_name,last_name']);
        foreach (['reason', 'branch_id', 'status', 'source', 'product_id'] as $f) {
            if (filled($v = $request->input($f))) {
                $query->where($f, $v);
            }
        }

        return DataTable::respond($request, $query, [
            'when'     => ['order' => 'occurred_at'],
            'item'     => ['search' => fn (Builder $w, string $like) => $w->orWhere('part_number', 'like', $like)->orWhere('description', 'like', $like)
                ->orWhereHas('product', fn ($q) => $q->where('sku', 'like', $like)->orWhere('name', 'like', $like))],
            'customer' => ['search' => ['contact_name', 'phone']],
            'reason'   => ['order' => 'reason'],
            'value'    => ['order' => 'estimated_value'],
            'status'   => ['order' => 'status'],
        ], fn (LostSale $s) => [
            'when'     => e(local_datetime($s->occurred_at)) . '<div class="muted small">' . e($s->branch?->code) . ' · ' . e(config("crm.lost_sales.sources.{$s->source}", $s->source)) . '</div>',
            'item'     => ($s->product ? '<a href="' . route('products.show', $s->product_id) . '" class="sku-link">' . e($s->product->sku) . '</a> ' : '<span class="badge badge-warning">Not in catalogue</span> ')
                        . e($s->product?->name ?? $s->part_number) . '<div class="muted small">' . e(\App\Services\Stock\Qty::show($s->quantity)) . ' × ' . e(\Illuminate\Support\Str::limit((string) $s->description, 70)) . '</div>',
            'customer' => e($s->customer?->name ?? $s->contact_name ?? 'Walk-in') . ($s->phone ? '<div class="muted small">' . e($s->phone) . '</div>' : ''),
            'reason'   => e($s->reasonLabel()) . ($s->competitor_price ? '<div class="muted small">Competitor ' . number_format((float) $s->competitor_price, 0) . ' vs ours ' . number_format((float) $s->our_price, 0) . '</div>' : ''),
            'value'    => number_format((float) $s->estimated_value, 0),
            'status'   => '<span class="badge' . ($s->status === 'recovered' ? ' badge-success' : ($s->status === 'notified' ? ' badge-info' : '')) . '">' . e(ucfirst($s->status)) . '</span>' . ($s->follow_up ? ' <span class="badge badge-warning" title="Customer agreed to be called when available">Call back</span>' : ''),
            'actions'  => $s->status === 'open' || $s->status === 'notified'
                ? '<div class="actions"><form method="POST" action="' . route('lost-sales.status', $s) . '">' . csrf_field() . '<input type="hidden" name="status" value="recovered"><button class="btn btn-secondary btn-sm" type="submit">Recovered</button></form>'
                  . '<form method="POST" action="' . route('lost-sales.status', $s) . '">' . csrf_field() . '<input type="hidden" name="status" value="closed"><button class="btn btn-ghost btn-sm" type="submit">Close</button></form></div>'
                : '',
        ], fn (Builder $q) => $q->orderByDesc('occurred_at'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'product_id'       => ['nullable', Rule::exists('products', 'id'), 'required_without_all:part_number,description'],
            'part_number'      => ['nullable', 'string', 'max:60'],
            'description'      => ['nullable', 'string', 'max:255'],
            'quantity'         => ['required', 'numeric', 'gt:0'],
            'reason'           => ['required', Rule::in(array_keys(config('crm.lost_sales.reasons')))],
            'source'           => ['required', Rule::in(array_keys(config('crm.lost_sales.sources')))],
            'customer_id'      => ['nullable', Rule::exists('customers', 'id')],
            'contact_name'     => ['nullable', 'string', 'max:150'],
            'phone'            => ['nullable', 'regex:/^\+?[0-9 ]{7,20}$/', 'required_if:follow_up,1'],
            'vehicle_model_id' => ['nullable', Rule::exists('vehicle_models', 'id')],
            'branch_id'        => ['nullable', Rule::exists('branches', 'id')],
            'competitor'       => ['nullable', 'string', 'max:120'],
            'competitor_price' => ['nullable', 'numeric', 'min:0'],
            'our_price'        => ['nullable', 'numeric', 'min:0'],
            'lead_time_days'   => ['nullable', 'integer', 'min:0', 'max:365'],
            'follow_up'        => ['nullable', 'boolean'],
            'follow_up_channel' => ['nullable', Rule::in(['call', 'sms', 'whatsapp', 'email'])],
        ], ['product_id.required_without_all' => 'Pick the product, or type the part number / description asked for.', 'phone.required_if' => 'A phone number is needed to call the customer back.']);
        $data['follow_up'] = $request->boolean('follow_up');
        $sale = $this->lost->capture($data, $request->user());

        return redirect()->route('lost-sales.index')->with('status', 'Recorded: ' . $sale->itemLabel() . ' — ' . $sale->reasonLabel() . '.');
    }

    public function status(Request $request, LostSale $lostSale): RedirectResponse
    {
        $status = $request->validate(['status' => ['required', Rule::in(['recovered', 'closed'])]])['status'];
        $lostSale->forceFill(['status' => $status])->save();

        return back()->with('status', 'Marked ' . $status . '.');
    }

    public function report(Request $request)
    {
        $from = $request->date('from') ?? now()->subDays(30)->startOfDay();
        $to   = $request->date('to') ? Carbon::parse($request->date('to'))->endOfDay() : now();
        $summary = $this->lost->summary(Carbon::parse($from), $to, $request->input('branch_id'));

        if ($request->query('export')) {
            return SimpleSheet::download('lost-sales-' . $from->format('Ymd') . '-' . $to->format('Ymd') . '.xlsx', 'Lost sales — top items',
                ['Item', 'Part no.', 'Times asked', 'Quantity', 'Value (KES)'],
                $summary['top_items']->map(fn ($r) => [$r->product ? "{$r->product->sku} {$r->product->name}" : ($r->description ?? '—'), $r->part_number, (int) $r->n, (float) $r->qty, (float) $r->v]),
                ['From' => $from->format('d M Y'), 'To' => $to->format('d M Y')]);
        }

        return view('lost-sales.report', $this->options() + ['summary' => $summary, 'from' => $from, 'to' => $to]);
    }

    private function options(): array
    {
        return [
            'branches' => Branch::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'models'   => VehicleModel::with('make')->orderBy('name')->get()->mapWithKeys(fn ($m) => [$m->id => trim(($m->make?->name ?? '') . ' ' . $m->name)])->sort(),
            'reasons'  => config('crm.lost_sales.reasons'),
            'sources'  => config('crm.lost_sales.sources'),
        ];
    }
}
