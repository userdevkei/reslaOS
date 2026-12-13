<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Party;
use App\Models\PartyContact;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\SupplierDocument;
use App\Models\SupplierReview;
use App\Services\Files\EvidenceService;
use App\Services\Parties\PartyMatcher;
use App\Services\Parties\PartyService;
use App\Services\Suppliers\SupplierPerformance;
use App\Services\Suppliers\SupplierService;
use App\Support\DataTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** M006 suppliers: master data on the shared party, onboarding workflow, documents, contacts and performance. */
class SupplierController extends Controller
{
    public const TABS = [
        'details'     => ['Details', 'file-text'],
        'contacts'    => ['Contacts', 'users'],
        'documents'   => ['Documents', 'paperclip'],
        'performance' => ['Performance', 'activity'],
        'orders'      => ['LPOs & receipts', 'file-text'],
        'history'     => ['History', 'clock'],
    ];

    public function __construct(private SupplierService $suppliers, private PartyService $parties) {}

    public function index(): View
    {
        return view('suppliers.index', [
            'counts' => Supplier::selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status'),
            'expiring' => SupplierDocument::whereIn('status', ['submitted', 'verified'])->whereNotNull('expires_on')
                ->whereDate('expires_on', '<=', today()->addDays((int) config('suppliers.expiry_warning_days', 30)))->count(),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $query = Supplier::query()->withCount([
            'purchaseOrders as open_orders_count' => fn ($q) => $q->whereIn('status', ['submitted', 'approved', 'partially_received']),
            'documents as expiring_count' => fn ($q) => $q->whereIn('status', ['submitted', 'verified'])->whereNotNull('expires_on')
                ->whereDate('expires_on', '<=', today()->addDays((int) config('suppliers.expiry_warning_days', 30))),
        ]);
        if (filled($s = $request->input('status'))) {
            $s === 'inactive' ? $query->where('is_active', false) : $query->where('status', $s);
        }
        if (filled($t = $request->input('type'))) {
            $query->where('type', $t);
        }
        if (filled($c = $request->input('category'))) {
            $query->where('category', $c);
        }

        return DataTable::respond($request, $query, [
            'name'    => ['search' => ['name', 'code', 'kra_pin'], 'order' => 'name'],
            'type'    => ['order' => 'type'],
            'contact' => ['search' => ['contact_person', 'phone', 'email']],
            'terms'   => ['order' => 'payment_terms_days'],
            'rating'  => ['order' => 'rating'],
            'open'    => ['order' => 'open_orders_count'],
            'status'  => ['order' => 'status'],
        ], fn (Supplier $s) => [
            'name'    => '<a href="' . route('suppliers.show', $s) . '" class="strong">' . e($s->name) . '</a><div class="muted small mono">' . e($s->code) . ($s->kra_pin ? ' · ' . e($s->kra_pin) : '') . '</div>',
            'type'    => e(Supplier::TYPES[$s->type] ?? $s->type) . ($s->category ? '<div class="muted small">' . e(Supplier::CATEGORIES[$s->category] ?? $s->category) . '</div>' : ''),
            'contact' => e($s->contact_person ?? '—') . '<div class="muted small">' . e(collect([$s->phone, $s->email])->filter()->implode(' · ')) . '</div>',
            'terms'   => e($s->currency . ' · ' . $s->payment_terms_days . ' days'),
            'rating'  => $s->rating !== null ? e(number_format($s->rating / 20, 1)) . ' / 5' : '<span class="muted">—</span>',
            'open'    => e($s->open_orders_count),
            'status'  => $s->statusBadge() . ($s->expiring_count ? ' <span class="badge badge-warning" title="Documents expired or expiring">' . e($s->expiring_count) . ' doc</span>' : ''),
            'actions' => '<div class="actions"><a href="' . route('suppliers.show', $s) . '" class="btn btn-secondary btn-sm">Open</a></div>',
        ], fn (Builder $q) => $q->orderBy('name'));
    }

    public function create(Request $request, PartyMatcher $matcher): View
    {
        $old = $request->old();

        return view('suppliers.create', [
            'supplier'   => new Supplier(['type' => 'local', 'currency' => 'KES', 'payment_terms_days' => 30, 'vat_registered' => true, 'is_active' => true]),
            'party'      => new Party(['country' => 'Kenya']),
            'candidates' => filled($old['display_name'] ?? null) ? $matcher->candidates($old) : collect(),
        ] + $this->options());
    }

    public function store(Request $request): RedirectResponse
    {
        [$party, $supplier] = $this->validated($request);
        $extra = $request->validate([
            'party_id'    => ['nullable', 'string', 'size:12', Rule::exists('parties', 'id')->whereNot('status', 'merged')],
            'confirm_new' => ['nullable', 'boolean'],
            'contact_name' => ['nullable', 'string', 'max:120'], 'contact_title' => ['nullable', 'string', 'max:80'],
            'contact_phone' => ['nullable', 'regex:/^\+?[0-9 ]{7,20}$/'], 'contact_email' => ['nullable', 'email', 'max:150'],
        ]);

        $s = $this->suppliers->create($party, $supplier, $request->user(), $extra['party_id'] ?? null, (bool) ($extra['confirm_new'] ?? false));
        if (filled($extra['contact_name'] ?? null)) {
            $this->parties->saveContact($s->party, ['name' => $extra['contact_name'], 'title' => $extra['contact_title'] ?? null,
                'phone' => $extra['contact_phone'] ?? null, 'email' => $extra['contact_email'] ?? null, 'is_primary' => true]);
            $this->suppliers->syncFromParty($s->party);
        }

        return redirect()->route('suppliers.show', [$s, 'documents'])->with('status', "{$s->name} saved as a draft. Upload the onboarding documents, then submit it for approval.");
    }

    public function show(Request $request, Supplier $supplier, string $tab = 'details'): View
    {
        abort_unless(array_key_exists($tab, self::TABS), 404);
        abort_if($tab === 'history' && Gate::denies('audit.view'), 403);
        $supplier->load(['party', 'creator', 'approver']);

        $view = ['supplier' => $supplier, 'party' => $supplier->party ?? new Party(), 'tab' => $tab, 'tabs' => self::TABS,
                 'canEdit' => Gate::allows('suppliers.manage') && $supplier->status !== 'blocked',
                 'issues' => $this->suppliers->complianceIssues($supplier)];

        $view += match ($tab) {
            'details'     => $this->options(),
            'contacts'    => ['contacts' => $supplier->party?->contacts()->get() ?? collect()],
            'documents'   => ['documents' => $supplier->documents()->with(['file', 'creator', 'verifier'])->orderByRaw("CASE status WHEN 'submitted' THEN 0 WHEN 'verified' THEN 1 WHEN 'expired' THEN 2 WHEN 'rejected' THEN 3 ELSE 4 END")->latest()->get(),
                              'types' => config('suppliers.document_types'), 'required' => config("suppliers.required.{$supplier->type}", [])],
            'performance' => $this->performanceTab($request, $supplier),
            'orders'      => ['orders' => $supplier->purchaseOrders()->latest('order_date')->limit(200)->get(),
                              'receipts' => $supplier->receipts()->with('purchaseOrder:id,number')->latest('document_date')->limit(200)->get()],
            'history'     => ['history' => AuditLog::query()
                ->where(fn ($q) => $q->where(['subject_type' => $supplier->getMorphClass(), 'subject_id' => $supplier->id])
                    ->orWhere('meta', 'like', '%"supplier_id":"' . $supplier->id . '"%')
                    ->when($supplier->party_id, fn ($q) => $q->orWhere(['subject_type' => (new Party)->getMorphClass(), 'subject_id' => $supplier->party_id])
                        ->orWhere('meta', 'like', '%"party_id":"' . $supplier->party_id . '"%')))
                ->orderByDesc('seq')->limit(150)->get()],
        };

        return view('suppliers.show', $view);
    }

    public function update(Request $request, Supplier $supplier): RedirectResponse
    {
        abort_if($supplier->status === 'blocked', 403, 'Unblock the supplier first.');
        [$party, $data] = $this->validated($request, $supplier);
        $this->suppliers->update($supplier, $party, $data, $request->user());

        return redirect()->route('suppliers.show', $supplier)->with('status', 'Supplier saved.');
    }

    /* -------------------------- contacts -------------------------- */

    public function contactStore(Request $request, Supplier $supplier): RedirectResponse
    {
        $this->parties->saveContact($supplier->party, $this->contactRules($request));
        $this->suppliers->syncFromParty($supplier->party);

        return redirect()->route('suppliers.show', [$supplier, 'contacts'])->with('status', 'Contact saved.');
    }

    public function contactUpdate(Request $request, Supplier $supplier, PartyContact $contact): RedirectResponse
    {
        abort_unless($contact->party_id === $supplier->party_id, 404);
        $this->parties->saveContact($supplier->party, $this->contactRules($request), $contact);
        $this->suppliers->syncFromParty($supplier->party);

        return redirect()->route('suppliers.show', [$supplier, 'contacts'])->with('status', 'Contact saved.');
    }

    public function contactDestroy(Supplier $supplier, PartyContact $contact): RedirectResponse
    {
        abort_unless($contact->party_id === $supplier->party_id, 404);
        $this->parties->deleteContact($contact);
        $this->suppliers->syncFromParty($supplier->party);

        return redirect()->route('suppliers.show', [$supplier, 'contacts'])->with('status', "{$contact->name} removed.");
    }

    /* -------------------------- documents -------------------------- */

    public function documentStore(Request $request, Supplier $supplier): RedirectResponse
    {
        $types = config('suppliers.document_types');
        $data  = $request->validate([
            'type'       => ['required', Rule::in(array_keys($types))],
            'number'     => ['nullable', 'string', 'max:80'],
            'issued_on'  => ['nullable', 'date', 'before_or_equal:today'],
            'expires_on' => [Rule::requiredIf(fn () => ! empty($types[$request->input('type')]['expires']) && $request->input('type') !== 'other'), 'nullable', 'date', 'after:issued_on'],
            'notes'      => ['nullable', 'string', 'max:255'],
            'file'       => ['required', 'file', 'mimes:' . implode(',', config('suppliers.mimes')), 'max:' . config('suppliers.max_kb')],
        ], ['expires_on.required' => 'This document has an expiry date — enter it.', 'file.max' => 'Files must be at most ' . round(config('suppliers.max_kb') / 1024) . ' MB.']);
        if ($data['type'] === 'kra_pin_certificate' && filled($data['number'] ?? null)) {
            $request->validate(['number' => ['regex:/^[A-Za-z][0-9]{9}[A-Za-z]$/']], ['number.regex' => 'A KRA PIN is a letter, 9 digits and a letter.']);
            $data['number'] = strtoupper($data['number']);
        }

        $doc = $this->suppliers->addDocument($supplier, $data, $request->file('file'), $request->user());

        return redirect()->route('suppliers.show', [$supplier, 'documents'])->with('status', "{$doc->typeLabel()} uploaded" . ($doc->status === 'verified' ? ' and verified.' : ' — awaiting verification.'));
    }

    public function documentShow(Request $request, Supplier $supplier, SupplierDocument $document, EvidenceService $evidence): BinaryFileResponse
    {
        abort_unless($document->supplier_id === $supplier->id && $document->file, 404);

        return $evidence->response($request, $document->file, $request->boolean('download'));
    }

    public function documentVerify(Request $request, Supplier $supplier, SupplierDocument $document, string $decision): RedirectResponse
    {
        abort_unless($document->supplier_id === $supplier->id, 404);
        $note = $request->validate(['note' => ['nullable', 'string', 'max:255']])['note'] ?? null;
        $this->suppliers->verifyDocument($document, $request->user(), $decision === 'verify', $note);

        return redirect()->route('suppliers.show', [$supplier, 'documents'])->with('status', $document->typeLabel() . ($decision === 'verify' ? ' verified.' : ' rejected.'));
    }

    /* -------------------------- reviews -------------------------- */

    public function reviewStore(Request $request, Supplier $supplier): RedirectResponse
    {
        $score = ['required', 'integer', 'between:1,5'];
        $data  = $request->validate([
            'period_end' => ['required', 'date', 'before_or_equal:today'],
            'quality' => $score, 'delivery' => $score, 'price' => $score, 'service' => $score,
            'comments' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->suppliers->addReview($supplier, $data, $request->user());

        return redirect()->route('suppliers.show', [$supplier, 'performance'])->with('status', 'Review recorded.');
    }

    /* ------------------------------------------------------------------ */

    private function performanceTab(Request $request, Supplier $supplier): array
    {
        $from = $request->date('from') ?? now()->subMonths(12)->startOfDay();
        $to   = $request->date('to') ?? now();

        return [
            'perf'    => app(SupplierPerformance::class)->for($supplier, Carbon::parse($from)->startOfDay(), Carbon::parse($to)->endOfDay()),
            'reviews' => $supplier->reviews()->with('reviewer')->latest('period_end')->get(),
        ];
    }

    private function options(): array
    {
        return [
            'types'      => Supplier::TYPES,
            'categories' => Supplier::CATEGORIES,
            'currencies' => array_combine(config('inventory.currencies'), config('inventory.currencies')),
        ];
    }

    /** @return array{0: array, 1: array} [party fields, supplier fields] */
    private function validated(Request $request, ?Supplier $supplier = null): array
    {
        $party = $request->validate([
            'display_name'    => ['required', 'string', 'max:190'],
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
        ], ['kra_pin.regex' => 'A KRA PIN is a letter, 9 digits and a letter (e.g. P051234567X).'], ['display_name' => 'name']);

        $data = $request->validate([
            'code'               => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('suppliers', 'code')->ignore($supplier?->id)],
            'type'               => ['required', Rule::in(array_keys(Supplier::TYPES))],
            'category'           => ['nullable', Rule::in(array_keys(Supplier::CATEGORIES))],
            'currency'           => ['required', Rule::in(config('inventory.currencies'))],
            'payment_terms_days' => ['required', 'integer', 'between:0,365'],
            'lead_time_days'     => ['nullable', 'integer', 'between:0,365'],
            'credit_limit'       => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'vat_registered'     => ['boolean'],
            'notes'              => ['nullable', 'string', 'max:500'],
            'is_active'          => ['boolean'],
            'bank_name'          => ['nullable', 'string', 'max:80'],
            'bank_branch'        => ['nullable', 'string', 'max:80'],
            'bank_account_name'  => ['nullable', 'string', 'max:120'],
            'bank_account_no'    => ['nullable', 'string', 'max:40', 'regex:/^[0-9A-Za-z -]+$/'],
            'mpesa_paybill'      => ['nullable', 'regex:/^[0-9]{5,10}$/'],
        ]);
        $data['vat_registered'] = $request->boolean('vat_registered');
        $data['is_active']      = $request->boolean('is_active', $supplier === null);

        return [$party, $data];
    }

    private function contactRules(Request $request): array
    {
        return $request->validate([
            'name'       => ['required', 'string', 'max:120'],
            'title'      => ['nullable', 'string', 'max:80'],
            'phone'      => ['nullable', 'regex:/^\+?[0-9 ]{7,20}$/'],
            'email'      => ['nullable', 'email', 'max:150'],
            'is_primary' => ['nullable', 'boolean'],
            'notes'      => ['nullable', 'string', 'max:255'],
        ]);
    }
}
