<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerCreditRequest;
use App\Models\CustomerPrice;
use App\Models\CustomerVehicle;
use App\Models\Party;
use App\Models\PartyContact;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\SalesOrder;
use App\Models\User;
use App\Models\VehicleModel;
use App\Services\Customers\CustomerService;
use App\Services\Parties\PartyMatcher;
use App\Services\Parties\PartyService;
use App\Support\DataTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** M011 Customers 360. */
class CustomerController extends Controller
{
    public const TABS = [
        'overview' => ['Overview', 'activity'],
        'details'  => ['Details', 'file-text'],
        'contacts' => ['Contacts', 'users'],
        'relationships' => ['Relationships & consent', 'link'],
        'vehicles' => ['Vehicles', 'truck'],
        'pricing'  => ['Prices', 'tag'],
        'credit'   => ['Credit', 'credit-card'],
        'timeline' => ['Timeline', 'clock'],
    ];

    public function __construct(private CustomerService $customers, private PartyService $parties) {}

    public function index(): View
    {
        return view('customers.index', ['branches' => Branch::where('is_active', true)->orderBy('name')->pluck('name', 'id')]);
    }

    public function data(Request $request): JsonResponse
    {
        $query = Customer::query()->with(['branch:id,code', 'accountManager:id,first_name,last_name'])
            ->withCount(['vehicles', 'orders as open_orders_count' => fn ($q) => $q->whereIn('status', ['pending_approval', 'confirmed'])]);
        foreach (['status', 'type', 'branch_id', 'payment_mode'] as $f) {
            if (filled($v = $request->input($f))) {
                $query->where($f, $v);
            }
        }
        if ($request->boolean('mine')) {
            $query->where('account_manager_id', $request->user()->id);
        }

        return DataTable::respond($request, $query, [
            'name'    => ['search' => fn (Builder $w, string $like) => $w->orWhere('name', 'like', $like)->orWhere('code', 'like', $like)->orWhere('kra_pin', 'like', $like)
                ->orWhereHas('vehicles', fn ($q) => $q->where('registration_norm', 'like', str_replace(' ', '', strtoupper($like)))->orWhere('vin', 'like', $like)), 'order' => 'name'],
            'contact' => ['search' => ['phone', 'email']],
            'type'    => ['order' => 'type'],
            'terms'   => ['order' => 'credit_limit'],
            'manager' => [],
            'open'    => ['order' => 'open_orders_count'],
            'status'  => ['order' => 'status'],
        ], fn (Customer $c) => [
            'name'    => '<a href="' . route('customers.show', $c) . '" class="strong">' . e($c->name) . '</a><div class="muted small mono">' . e($c->code) . ($c->kra_pin ? ' · ' . e($c->kra_pin) : '') . '</div>',
            'contact' => e(collect([$c->phone, $c->email])->filter()->implode(' · ') ?: '—') . ($c->vehicles_count ? '<div class="muted small">' . e($c->vehicles_count) . ' vehicle(s)</div>' : ''),
            'type'    => e($c->typeLabel()) . ($c->branch ? '<div class="muted small">' . e($c->branch->code) . '</div>' : ''),
            'terms'   => e($c->termsLabel()),
            'manager' => e($c->accountManager?->name ?? '—'),
            'open'    => e($c->open_orders_count),
            'status'  => $c->statusBadge(),
            'actions' => '<div class="actions">'
                . (Gate::allows('quotations.create') && $c->status !== 'blocked' ? '<a href="' . route('quotations.create', ['customer' => $c->id]) . '" class="btn btn-primary btn-sm">Quote</a>' : '')
                . '<a href="' . route('customers.show', $c) . '" class="btn btn-secondary btn-sm">Open</a></div>',
        ], fn (Builder $q) => $q->orderBy('name'));
    }

    /** Choices.js remote search: [{value, label}] */
    public function search(Request $request): JsonResponse
    {
        abort_unless($request->user()->canAny(['customers.view', 'quotations.create', 'orders.counter']), 403);
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $reg  = CustomerVehicle::normaliseReg($q);

        $items = Customer::query()->where('status', '!=', 'blocked')
            ->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('code', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('kra_pin', 'like', $like)
                ->when($reg && strlen($reg) >= 3, fn ($x) => $x->orWhereHas('vehicles', fn ($v) => $v->where('registration_norm', 'like', $reg . '%'))))
            ->orderBy('name')->limit(30)->get(['id', 'code', 'name', 'phone', 'status']);

        return response()->json($items->map(fn (Customer $c) => [
            'value' => $c->id, 'label' => "{$c->name} ({$c->code})" . ($c->phone ? " · {$c->phone}" : '') . ($c->status === 'on_hold' ? ' [On hold]' : ''),
        ]));
    }

    /** Vehicles of a customer for the quotation form. */
    public function vehicles(Customer $customer): JsonResponse
    {
        return response()->json($customer->vehicles()->where('is_active', true)->with('vehicleModel.make')->get()
            ->map(fn (CustomerVehicle $v) => ['value' => $v->id, 'label' => $v->label()]));
    }

    public function create(Request $request, PartyMatcher $matcher): View
    {
        $old = $request->old();

        return view('customers.create', [
            'customer'   => new Customer(['type' => 'retail', 'branch_id' => Branch::where('is_active', true)->value('id'), 'account_manager_id' => $request->user()->id]),
            'party'      => new Party(['kind' => 'organization', 'country' => 'Kenya']),
            'candidates' => filled($old['display_name'] ?? null) || filled($old['first_name'] ?? null) ? $matcher->candidates($old) : collect(),
        ] + $this->options());
    }

    public function store(Request $request): RedirectResponse
    {
        [$party, $data] = $this->validated($request);
        $extra = $request->validate([
            'party_id'    => ['nullable', 'string', 'size:12', Rule::exists('parties', 'id')->whereNot('status', 'merged')],
            'confirm_new' => ['nullable', 'boolean'],
        ]);
        $c = $this->customers->create($party, $data, $request->user(), $extra['party_id'] ?? null, (bool) ($extra['confirm_new'] ?? false));

        return redirect()->route('customers.show', $c)->with('status', "{$c->name} added as {$c->code}.");
    }

    public function show(Customer $customer, string $tab = 'overview'): View
    {
        abort_unless(array_key_exists($tab, self::TABS), 404);
        $customer->load(['party', 'branch', 'accountManager', 'priceList', 'creator']);

        $view = ['customer' => $customer, 'party' => $customer->party, 'tab' => $tab, 'tabs' => self::TABS,
                 'canEdit' => Gate::allows('customers.manage'), 'exposure' => $this->customers->exposure($customer)];

        $view += match ($tab) {
            'overview' => [
                'quotes'   => $customer->quotations()->whereNotIn('status', ['superseded'])->latest('quote_date')->limit(10)->get(),
                'orders'   => $customer->orders()->latest('order_date')->limit(10)->get(),
                'notes'    => $customer->notesLog()->with('author')->limit(5)->get(),
                'stats'    => [
                    'quotes_open' => $customer->quotations()->whereIn('status', ['draft', 'pending_approval', 'approved', 'sent', 'partially_accepted'])->count(),
                    'orders_open' => $customer->orders()->whereIn('status', ['pending_approval', 'confirmed'])->count(),
                    'ordered_12m' => (float) $customer->orders()->whereIn('status', ['confirmed', 'completed', 'closed'])->where('order_date', '>=', now()->subYear())->sum('total'),
                    'win_rate'    => $this->winRate($customer),
                ],
            ],
            'details'  => $this->options(),
            'contacts' => ['contacts' => $customer->party->contacts()->get()],
            'relationships' => [
                'relations' => \App\Models\CustomerRelationship::with(['customer:id,code,name', 'related:id,code,name', 'party:id,display_name', 'creator'])
                    ->where(fn ($q) => $q->where('customer_id', $customer->id)->orWhere('related_customer_id', $customer->id))->latest()->get(),
                'consent'   => app(\App\Services\Crm\ConsentService::class)->matrix($customer->party),
            ],
            'vehicles' => ['vehicles' => $customer->vehicles()->with('vehicleModel.make')->get(),
                           'models' => VehicleModel::with('make')->orderBy('name')->get()->mapWithKeys(fn ($m) => [$m->id => trim(($m->make?->name ?? '') . ' ' . $m->name)])->sort()],
            'pricing'  => ['prices' => $customer->prices()->with('product:id,sku,name')->orderByDesc('valid_from')->get()],
            'credit'   => ['requests' => $customer->creditRequests()->with('creator')->get()],
            'timeline' => ['timeline' => $this->timeline($customer)],
        };

        return view('customers.show', $view);
    }

    /** FR-01: link this account to another account (or a party that is not a customer). */
    public function relationshipStore(Request $request, Customer $customer): RedirectResponse
    {
        $d = $request->validate([
            'type'                => ['required', Rule::in(array_keys(\App\Models\CustomerRelationship::TYPES))],
            'related_customer_id' => ['required', Rule::exists('customers', 'id'), Rule::notIn([$customer->id])],
            'note'                => ['nullable', 'string', 'max:255'],
            'valid_from'          => ['nullable', 'date'],
            'valid_to'            => ['nullable', 'date', 'after_or_equal:valid_from'],
        ], ['related_customer_id.not_in' => 'An account cannot be related to itself.']);
        if (\App\Models\CustomerRelationship::where(['customer_id' => $customer->id, 'related_customer_id' => $d['related_customer_id'], 'type' => $d['type']])->exists()) {
            return back()->withErrors(['related_customer_id' => 'That relationship is already recorded.'])->withInput();
        }
        $rel = \App\Models\CustomerRelationship::create($d + ['customer_id' => $customer->id, 'created_by' => $request->user()->id]);
        audit('customer.relationship_added', "{$customer->name}: " . $rel->labelFor($customer) . ' ' . $rel->otherName($customer), $customer, [], $d);

        return redirect()->route('customers.show', [$customer, 'relationships'])->with('status', 'Relationship recorded.');
    }

    public function relationshipDestroy(Customer $customer, \App\Models\CustomerRelationship $relationship): RedirectResponse
    {
        abort_unless(in_array($customer->id, [$relationship->customer_id, $relationship->related_customer_id], true), 404);
        audit('customer.relationship_removed', "{$customer->name}: removed " . $relationship->labelFor($customer) . ' ' . $relationship->otherName($customer), $customer,
            $relationship->only(['type', 'customer_id', 'related_customer_id']), []);
        $relationship->delete();

        return redirect()->route('customers.show', [$customer, 'relationships'])->with('status', 'Relationship removed.');
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        [$party, $data] = $this->validated($request);
        $this->customers->update($customer, $party, $data, $request->user());

        return redirect()->route('customers.show', [$customer, 'details'])->with('status', 'Customer saved.');
    }

    public function status(Request $request, Customer $customer): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(Customer::STATUSES))], 'reason' => ['nullable', 'string', 'max:255']]);
        $this->customers->setStatus($customer, $data['status'], $data['reason'] ?? null, $request->user());

        return back()->with('status', "{$customer->name} is now " . strtolower(Customer::STATUSES[$data['status']][0]) . '.');
    }

    /* ---------------- contacts (shared with the party) ---------------- */

    public function contactStore(Request $request, Customer $customer): RedirectResponse
    {
        $this->parties->saveContact($customer->party, $this->contactRules($request));
        $this->customers->syncFromParty($customer->party);

        return redirect()->route('customers.show', [$customer, 'contacts'])->with('status', 'Contact saved.');
    }

    public function contactDestroy(Customer $customer, PartyContact $contact): RedirectResponse
    {
        abort_unless($contact->party_id === $customer->party_id, 404);
        $this->parties->deleteContact($contact);
        $this->customers->syncFromParty($customer->party);

        return redirect()->route('customers.show', [$customer, 'contacts'])->with('status', "{$contact->name} removed.");
    }

    /* ---------------- vehicles ---------------- */

    public function vehicleStore(Request $request, Customer $customer): RedirectResponse
    {
        return $this->saveVehicle($request, $customer, null);
    }

    public function vehicleUpdate(Request $request, Customer $customer, CustomerVehicle $vehicle): RedirectResponse
    {
        abort_unless($vehicle->customer_id === $customer->id, 404);

        return $this->saveVehicle($request, $customer, $vehicle);
    }

    private function saveVehicle(Request $request, Customer $customer, ?CustomerVehicle $vehicle): RedirectResponse
    {
        $data = $request->validate([
            'registration'     => ['nullable', 'string', 'max:15', 'required_without:vin'],
            'vin'              => ['nullable', 'string', 'max:30'],
            'vehicle_model_id' => ['nullable', Rule::exists('vehicle_models', 'id')],
            'engine_no'        => ['nullable', 'string', 'max:30'],
            'year'             => ['nullable', 'integer', 'between:1970,' . (now()->year + 1)],
            'colour'           => ['nullable', 'string', 'max:30'],
            'odometer_km'      => ['nullable', 'integer', 'min:0', 'max:5000000'],
            'notes'            => ['nullable', 'string', 'max:255'],
            'is_active'        => ['nullable', 'boolean'],
        ], ['registration.required_without' => 'Enter the registration or the chassis (VIN).']);
        $data['is_active'] = $request->boolean('is_active', true);
        $this->customers->saveVehicle($customer, $data, $vehicle);

        return redirect()->route('customers.show', [$customer, 'vehicles'])->with('status', 'Vehicle saved.');
    }

    /* ---------------- customer prices ---------------- */

    public function priceStore(Request $request, Customer $customer): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', Rule::exists('products', 'id')],
            'price'      => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'valid_from' => ['nullable', 'date'],
            'valid_to'   => ['nullable', 'date', 'after_or_equal:valid_from'],
            'reference'  => ['nullable', 'string', 'max:80'],
        ]);
        CustomerPrice::create($data + ['customer_id' => $customer->id, 'created_by' => $request->user()->id]);

        return redirect()->route('customers.show', [$customer, 'pricing'])->with('status', 'Customer price saved.');
    }

    public function priceDestroy(Customer $customer, CustomerPrice $price): RedirectResponse
    {
        abort_unless($price->customer_id === $customer->id, 404);
        $price->delete();

        return redirect()->route('customers.show', [$customer, 'pricing'])->with('status', 'Customer price removed.');
    }

    /* ---------------- credit ---------------- */

    public function creditStore(Request $request, Customer $customer): RedirectResponse
    {
        $data = $request->validate([
            'requested_limit' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'requested_days'  => ['required', 'integer', 'between:0,180'],
            'reason'          => ['required', 'string', 'max:500'],
        ]);
        $req = $this->customers->requestCredit($customer, (float) $data['requested_limit'], (int) $data['requested_days'], $data['reason'], $request->user());

        return redirect()->route('customers.show', [$customer, 'credit'])->with('status', $req->status === 'approved'
            ? "{$req->number} approved — new terms apply." : "{$req->number} sent for approval.");
    }

    public function creditRequest(CustomerCreditRequest $creditRequest): RedirectResponse
    {
        return redirect()->route('customers.show', [$creditRequest->customer_id, 'credit']);
    }

    /* ---------------- notes ---------------- */

    public function noteStore(Request $request, Customer $customer): RedirectResponse
    {
        $data = $request->validate([
            'kind'           => ['required', Rule::in(array_keys(config('sales.note_kinds')))],
            'body'           => ['required', 'string', 'max:5000'],
            'next_action'    => ['nullable', 'string', 'max:190'],
            'next_action_at' => ['nullable', 'date', 'after:now', 'required_with:next_action'],
        ], ['next_action_at.required_with' => 'When should the next action happen?']);
        $this->customers->addNote($customer, $data, $request->user());

        return redirect()->route('customers.show', [$customer, 'timeline'])->with('status', 'Note added.');
    }

    /* ------------------------------------------------------------------ */

    /** Quotes, orders, deliveries, notes, credit and audit events, newest first. */
    private function timeline(Customer $customer)
    {
        $items = collect();
        foreach ($customer->notesLog()->with('author')->limit(100)->get() as $n) {
            $items->push(['at' => $n->created_at, 'icon' => 'message', 'kind' => config("sales.note_kinds.{$n->kind}", $n->kind), 'title' => $n->body,
                'meta' => $n->author?->name, 'next' => $n->next_action ? $n->next_action . ($n->next_action_at ? ' · ' . local_datetime($n->next_action_at) : '') : null, 'url' => null]);
        }
        foreach ($customer->quotations()->latest()->limit(100)->get() as $q) {
            $items->push(['at' => $q->created_at, 'icon' => 'file-text', 'kind' => 'Quotation', 'title' => $q->reference() . ' · KES ' . number_format((float) $q->total, 2),
                'meta' => strip_tags($q->statusBadge()), 'next' => null, 'url' => route('quotations.show', $q)]);
        }
        foreach ($customer->orders()->with('deliveries')->latest()->limit(100)->get() as $o) {
            $items->push(['at' => $o->created_at, 'icon' => 'box', 'kind' => 'Order', 'title' => $o->number . ' · KES ' . number_format((float) $o->total, 2),
                'meta' => strip_tags($o->statusBadge()), 'next' => null, 'url' => route('orders.show', $o)]);
            foreach ($o->deliveries as $d) {
                $items->push(['at' => $d->created_at, 'icon' => 'truck', 'kind' => 'Delivery', 'title' => "{$d->number} for {$o->number}", 'meta' => $d->received_by, 'next' => null, 'url' => route('orders.show', $o)]);
            }
        }
        foreach ($customer->creditRequests()->get() as $r) {
            $items->push(['at' => $r->created_at, 'icon' => 'credit-card', 'kind' => 'Credit request', 'title' => "{$r->number}: KES " . number_format((float) $r->requested_limit, 0) . ", {$r->requested_days} days",
                'meta' => ucfirst($r->status), 'next' => null, 'url' => null]);
        }
        if (Gate::allows('audit.view')) {
            AuditLog::where(['subject_type' => $customer->getMorphClass(), 'subject_id' => $customer->id])->orderByDesc('seq')->limit(50)->get()
                ->each(fn ($a) => $items->push(['at' => $a->created_at, 'icon' => 'edit', 'kind' => 'Change', 'title' => $a->description, 'meta' => $a->causer_name, 'next' => null, 'url' => null]));
        }

        return $items->sortByDesc('at')->values();
    }

    private function winRate(Customer $customer): ?float
    {
        $decided = $customer->quotations()->whereIn('status', ['accepted', 'partially_accepted', 'closed', 'declined', 'expired'])->count();
        $won     = $customer->quotations()->whereIn('status', ['accepted', 'partially_accepted', 'closed'])->whereHas('acceptances')->count();

        return $decided ? round($won / $decided * 100, 1) : null;
    }

    private function options(): array
    {
        return [
            'types'      => config('sales.customer_types'),
            'sources'    => config('sales.customer_sources'),
            'branches'   => Branch::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'priceLists' => PriceList::where('is_active', true)->orderBy('name')->get()->mapWithKeys(fn ($l) => [$l->id => "{$l->name} ({$l->code})"]),
            'managers'   => User::where('is_active', true)->orderBy('first_name')->get()->mapWithKeys(fn ($u) => [$u->id => $u->name]),
        ];
    }

    /** @return array{0: array, 1: array} */
    /* ---------------- Excel / CSV ---------------- */

    public function template(\App\Services\Customers\CustomerSheet $sheet)
    {
        return \App\Support\SheetReader::download($sheet->template(false), 'customers-template.xlsx');
    }

    public function export(\App\Services\Customers\CustomerSheet $sheet)
    {
        return \App\Support\SheetReader::download($sheet->template(true), 'customers-' . today()->format('Ymd') . '.xlsx');
    }

    public function import(Request $request, \App\Services\Customers\CustomerSheet $sheet): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:10240'], 'check_only' => ['nullable', 'boolean'], 'send_invites' => ['nullable', 'boolean']]);
        $r = $sheet->import($request->file('file'), $request->boolean('check_only'), $request->boolean('send_invites'), $request->user());

        $msg = ($r['check_only'] ? 'Check passed — nothing saved yet: ' : 'Customers loaded: ')
            . "{$r['created']} new, {$r['linked']} linked to existing parties, {$r['updated']} " . ($r['check_only'] ? 'to update' : 'changed')
            . ($r['check_only'] ? '' : ", {$r['unchanged']} unchanged")
            . ($r['logins'] ? ", {$r['logins']} portal login(s)" . ($r['check_only'] ? ' to create' : ' created') : '') . '.';
        if (! $r['check_only'] && $r['logins'] && $request->boolean('send_invites')) {
            $msg .= " Set-password links emailed: {$r['invited']}." . ($r['invite_errors'] ? ' Could not email: ' . implode(', ', array_slice($r['invite_errors'], 0, 10)) . ' — use "Send reset link" under Users.' : '');
        }

        return redirect()->route('customers.index')->with('status', $msg . ($r['check_only'] ? ' Upload again without "Check only" to save.' : ''));
    }

    private function validated(Request $request): array
    {
        $party = $request->validate([
            'kind'            => ['required', Rule::in(array_keys(Party::KINDS))],
            'display_name'    => [Rule::requiredIf($request->input('kind') !== 'person'), 'nullable', 'string', 'max:190'],
            'first_name'      => [Rule::requiredIf($request->input('kind') === 'person'), 'nullable', 'string', 'max:60'],
            'last_name'       => ['nullable', 'string', 'max:60'],
            'legal_name'      => ['nullable', 'string', 'max:190'],
            'kra_pin'         => ['nullable', 'regex:/^[A-Za-z][0-9]{9}[A-Za-z]$/'],
            'registration_no' => ['nullable', 'string', 'max:50'],
            'phone'           => ['nullable', 'regex:/^\+?[0-9 ]{7,20}$/'],
            'phone_alt'       => ['nullable', 'regex:/^\+?[0-9 ]{7,20}$/'],
            'email'           => ['nullable', 'email', 'max:150'],
            'address'         => ['nullable', 'string', 'max:255'],
            'city'            => ['nullable', 'string', 'max:80'],
            'country'         => ['nullable', 'string', 'max:80'],
        ], ['kra_pin.regex' => 'A KRA PIN is a letter, 9 digits and a letter.'], ['display_name' => 'name']);

        $data = $request->validate([
            'type'               => ['required', Rule::in(array_keys(config('sales.customer_types')))],
            'branch_id'          => ['nullable', Rule::exists('branches', 'id')],
            'account_manager_id' => ['nullable', Rule::exists('users', 'id')],
            'price_list_id'      => ['nullable', Rule::exists('price_lists', 'id')],
            'source'             => ['nullable', Rule::in(array_keys(config('sales.customer_sources')))],
            'notes'              => ['nullable', 'string', 'max:1000'],
            'consent_sms'        => ['boolean'], 'consent_email' => ['boolean'], 'consent_whatsapp' => ['boolean'],
            'consent_source'     => ['nullable', 'string', 'max:60'],
        ]);
        foreach (['consent_sms', 'consent_email', 'consent_whatsapp'] as $c) {
            $data[$c] = $request->boolean($c);
        }
        if (! Gate::allows('pricing.manage') && ! $request->user()->is_platform_admin) {
            unset($data['price_list_id']);   // tier changes are a pricing decision
        }

        return [$party, $data];
    }

    private function contactRules(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'], 'title' => ['nullable', 'string', 'max:80'],
            'phone' => ['nullable', 'regex:/^\+?[0-9 ]{7,20}$/'], 'email' => ['nullable', 'email', 'max:150'],
            'is_primary' => ['nullable', 'boolean'], 'notes' => ['nullable', 'string', 'max:255'],
        ]);
    }
}
