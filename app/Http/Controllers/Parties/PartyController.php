<?php

namespace App\Http\Controllers\Parties;

use App\Http\Controllers\Controller;
use App\Models\Party;
use App\Models\PartyContact;
use App\Services\Parties\PartyMatcher;
use App\Services\Parties\PartyService;
use App\Services\Suppliers\SupplierService;
use App\Support\DataTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** FND-02 party directory: one record per organisation/person, duplicate detection and merge. */
class PartyController extends Controller
{
    public function __construct(private PartyService $parties, private PartyMatcher $matcher) {}

    public function index(): View
    {
        return view('parties.index', ['roles' => Party::ROLES]);
    }

    public function data(Request $request): JsonResponse
    {
        $query = Party::query()->withCount('contacts');
        $status = $request->input('status', 'live');
        $status === 'live' ? $query->where('status', '!=', 'merged') : ($status ? $query->where('status', $status) : null);
        if (filled($role = $request->input('role'))) {
            $query->whereJsonContains('roles', $role);
        }

        return DataTable::respond($request, $query, [
            'name'    => ['search' => ['display_name', 'legal_name', 'kra_pin', 'registration_no'], 'order' => 'display_name'],
            'contact' => ['search' => fn (Builder $w, string $like) => $w->orWhere('phone', 'like', $like)->orWhere('email', 'like', $like)
                ->orWhereHas('contacts', fn ($q) => $q->where('name', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('email', 'like', $like))],
            'roles'   => [],
            'city'    => ['search' => ['city'], 'order' => 'city'],
            'status'  => ['order' => 'status'],
        ], fn (Party $p) => [
            'name'    => '<a href="' . route('parties.show', $p) . '" class="strong">' . e($p->display_name) . '</a>'
                       . '<div class="muted small">' . e(collect([Party::KINDS[$p->kind] ?? $p->kind, $p->kra_pin])->filter()->implode(' · ')) . '</div>',
            'contact' => e(collect([$p->phone, $p->email])->filter()->implode(' · ') ?: '—') . '<div class="muted small">' . e($p->contacts_count) . ' contact(s)</div>',
            'roles'   => e($p->rolesLabel() ?: '—'),
            'city'    => e($p->city ?? '—'),
            'status'  => $p->statusBadge(),
            'actions' => '<div class="actions"><a href="' . route('parties.show', $p) . '" class="btn btn-secondary btn-sm">Open</a></div>',
        ], fn (Builder $q) => $q->orderBy('display_name'));
    }

    public function create(Request $request): View
    {
        $old = $request->old();

        return view('parties.create', [
            'party'      => new Party(['kind' => 'organization', 'country' => 'Kenya']),
            'candidates' => filled($old['display_name'] ?? null) || filled($old['first_name'] ?? null) ? $this->matcher->candidates($old) : collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data  = $this->validated($request);
        $roles = $request->validate(['roles' => ['nullable', 'array'], 'roles.*' => [Rule::in(array_keys(Party::ROLES))]])['roles'] ?? [];
        $party = $this->parties->create($data, $request->user(), $roles, $request->boolean('confirm_new'));

        return redirect()->route('parties.show', $party)->with('status', "{$party->display_name} created.");
    }

    public function show(Party $party): View
    {
        $party->load(['contacts', 'suppliers', 'mergedInto', 'creator']);

        return view('parties.show', [
            'party'      => $party,
            'candidates' => $party->status === 'merged' ? collect() : $this->matcher->candidates($party->only(PartyService::FIELDS) + ['contacts' => $party->contacts->toArray()], $party->id),
            'merged'     => Party::where('merged_into_id', $party->id)->get(),
        ]);
    }

    public function update(Request $request, Party $party, SupplierService $suppliers): RedirectResponse
    {
        $data  = $this->validated($request);
        $roles = $request->validate(['roles' => ['nullable', 'array'], 'roles.*' => [Rule::in(array_keys(Party::ROLES))]])['roles'] ?? [];
        // Roles held through a module record (e.g. a supplier) cannot be removed here.
        if ($party->suppliers()->exists()) {
            $roles[] = 'supplier';
        }
        if (\App\Models\Customer::where('party_id', $party->id)->exists()) {
            $roles[] = 'customer';
        }
        $this->parties->update($party, $data);
        $party->forceFill(['roles' => array_values(array_unique($roles))])->save();
        $suppliers->syncFromParty($party);
        app(\App\Services\Customers\CustomerService::class)->syncFromParty($party);

        return redirect()->route('parties.show', $party)->with('status', 'Party saved.');
    }

    public function contactStore(Request $request, Party $party, SupplierService $suppliers): RedirectResponse
    {
        $this->parties->saveContact($party, $this->contactRules($request));
        $suppliers->syncFromParty($party);
        app(\App\Services\Customers\CustomerService::class)->syncFromParty($party);

        return redirect()->route('parties.show', $party)->with('status', 'Contact saved.');
    }

    public function contactDestroy(Party $party, PartyContact $contact, SupplierService $suppliers): RedirectResponse
    {
        abort_unless($contact->party_id === $party->id, 404);
        $this->parties->deleteContact($contact);
        $suppliers->syncFromParty($party);
        app(\App\Services\Customers\CustomerService::class)->syncFromParty($party);

        return redirect()->route('parties.show', $party)->with('status', "{$contact->name} removed.");
    }

    /** Merge {duplicate} into {party} (the record being viewed survives). */
    public function merge(Request $request, Party $party, SupplierService $suppliers): RedirectResponse
    {
        $data = $request->validate([
            'duplicate_id' => ['required', 'string', 'size:12', Rule::exists('parties', 'id')->whereNot('status', 'merged')],
            'note'         => ['nullable', 'string', 'max:255'],
        ]);
        $duplicate = Party::findOrFail($data['duplicate_id']);
        $survivor  = $this->parties->merge($party, $duplicate, $request->user(), $data['note'] ?? null);
        $suppliers->syncFromParty($survivor);
        app(\App\Services\Customers\CustomerService::class)->syncFromParty($survivor);

        return redirect()->route('parties.show', $survivor)->with('status', "{$duplicate->display_name} merged into {$survivor->display_name}.");
    }

    /** Live duplicate check for create forms (returns an HTML fragment). */
    public function check(Request $request): Response
    {
        abort_unless($request->user()->canAny(['parties.manage', 'parties.view', 'suppliers.manage']), 403);
        $data = $request->only(['display_name', 'legal_name', 'first_name', 'last_name', 'kra_pin', 'phone', 'email']);
        if (blank($data['display_name'] ?? null) && filled($data['first_name'] ?? null)) {
            $data['display_name'] = trim(($data['first_name'] ?? '') . ' ' . ($data['last_name'] ?? ''));
        }
        $candidates = collect(array_filter($data))->isEmpty() ? collect() : $this->matcher->candidates($data, $request->input('except'));

        return response()->view('parties.partials.duplicates', ['candidates' => $candidates, 'selectable' => $request->boolean('selectable')]);
    }

    /* ------------------------------------------------------------------ */

    private function validated(Request $request): array
    {
        return $request->validate([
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
            'website'         => ['nullable', 'string', 'max:150'],
            'address'         => ['nullable', 'string', 'max:255'],
            'city'            => ['nullable', 'string', 'max:80'],
            'country'         => ['nullable', 'string', 'max:80'],
            'notes'           => ['nullable', 'string', 'max:2000'],
        ], ['kra_pin.regex' => 'A KRA PIN is a letter, 9 digits and a letter.'], ['display_name' => 'name']);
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
