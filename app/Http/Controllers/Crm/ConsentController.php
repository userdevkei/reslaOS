<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\Consent;
use App\Models\ConsentSuppression;
use App\Models\DataSubjectRequest;
use App\Models\Party;
use App\Services\Crm\ConsentService;
use App\Services\Files\EvidenceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** M039 consent register, suppression list and data-subject requests. */
class ConsentController extends Controller
{
    public function __construct(private ConsentService $consent) {}

    public function index(Request $request): View
    {
        return view('consent.index', [
            'tab'          => $tab = in_array($request->query('tab'), ['requests', 'suppressions', 'changes'], true) ? $request->query('tab') : 'requests',
            'requests'     => DataSubjectRequest::with(['party', 'handler'])->orderByRaw("CASE status WHEN 'open' THEN 0 WHEN 'in_progress' THEN 1 ELSE 2 END")->orderBy('due_at')->limit(300)->get(),
            'suppressions' => ConsentSuppression::with('party')->latest()->limit(500)->get(),
            'changes'      => Consent::with(['party:id,display_name', 'capturer'])->orderByDesc('captured_at')->limit(300)->get(),
            'overdue'      => DataSubjectRequest::whereIn('status', ['open', 'in_progress'])->where('due_at', '<', now())->count(),
        ]);
    }

    public function party(Party $party): View
    {
        return view('consent.party', [
            'party'   => $party,
            'matrix'  => $this->consent->matrix($party),
            'history' => $party->consents()->with(['capturer', 'evidence'])->get(),
            'handles' => collect($this->consent->handles($party))->map(fn ($h) => ['handle' => $h, 'suppressed' => ConsentSuppression::where('handle', $h)->get()]),
            'requests'=> DataSubjectRequest::where('party_id', $party->id)->latest()->get(),
        ]);
    }

    public function record(Request $request, Party $party): RedirectResponse
    {
        $data = $request->validate([
            'purpose'  => ['required', Rule::in(array_keys(config('crm.consent.purposes')))],
            'channels' => ['required', 'array', 'min:1'], 'channels.*' => [Rule::in(array_keys(config('crm.consent.channels')))],
            'status'   => ['required', Rule::in(['granted', 'withdrawn'])],
            'source'   => ['required', Rule::in(array_keys(config('crm.consent.sources')))],
            'notes'    => ['nullable', 'string', 'max:255'],
            'evidence' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ], ['channels.required' => 'Tick at least one channel.']);
        $file = $request->file('evidence');
        foreach ($data['channels'] as $i => $ch) {
            $this->consent->record($party, $data['purpose'], $ch, $data['status'], $data['source'], $request->user(), ['notes' => $data['notes'] ?? null], $i === 0 ? $file : null);
        }

        return redirect()->route('consent.party', $party)->with('status', 'Consent ' . $data['status'] . ' for ' . count($data['channels']) . ' channel(s).');
    }

    public function evidence(Request $request, Consent $consent, EvidenceService $evidence)
    {
        abort_unless($consent->evidence, 404);

        return $evidence->response($request, $consent->evidence);
    }

    public function export(Party $party): StreamedResponse
    {
        audit('exported', "Personal data export for {$party->display_name}", $party, [], [], ['party_id' => $party->id]);

        return response()->streamDownload(fn () => print(json_encode($this->consent->export($party), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
            'personal-data-' . str($party->display_name)->slug() . '-' . today()->format('Ymd') . '.json', ['Content-Type' => 'application/json']);
    }

    /* ---------------- suppressions ---------------- */

    public function suppress(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'channel' => ['required', Rule::in(['sms', 'whatsapp', 'email', 'all'])],
            'handle'  => ['required', 'string', 'max:150'],
            'reason'  => ['required', Rule::in(['manual', 'complaint', 'bounce', 'stop_reply', 'erasure'])],
            'notes'   => ['nullable', 'string', 'max:255'],
        ]);
        $party = app(\App\Services\Crm\ThreadService::class)->partyFor($data['handle']);
        $this->consent->suppress($data['channel'], $data['handle'], $data['reason'], $party, $request->user(), $data['notes'] ?? null);

        return back()->with('status', "{$data['handle']} will not receive marketing" . ($data['channel'] === 'all' ? '' : " by {$data['channel']}") . '.');
    }

    public function unsuppress(Request $request, ConsentSuppression $suppression): RedirectResponse
    {
        $request->validate(['note' => ['required', 'string', 'max:255']], ['note.required' => 'Say why (e.g. customer opted in again in writing).']);
        audit('deleted', "Suppression removed for {$suppression->handle}: " . $request->input('note'), $suppression, [], []);
        $suppression->delete();

        return back()->with('status', 'Removed from the suppression list.');
    }

    /* ---------------- data-subject requests ---------------- */

    public function requestStore(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'party_id'       => ['nullable', Rule::exists('parties', 'id')],
            'requester_name' => ['required', 'string', 'max:120'],
            'contact'        => ['required', 'string', 'max:150'],
            'type'           => ['required', Rule::in(array_keys(config('crm.consent.dsr_types')))],
            'details'        => ['required', 'string', 'max:5000'],
            'identity_check' => ['required', 'string', 'max:120'],
            'received_at'    => ['nullable', 'date', 'before_or_equal:now'],
        ], ['identity_check.required' => 'Record how the requester\'s identity was verified before acting on the request.']);
        $dsr = $this->consent->openRequest($data, filled($data['party_id'] ?? null) ? Party::find($data['party_id']) : null, $request->user());

        return redirect()->route('consent.requests.show', $dsr)->with('status', "{$dsr->number} opened — due " . $dsr->due_at->format('d M Y') . '.');
    }

    public function requestShow(DataSubjectRequest $dsr): View
    {
        return view('consent.request', ['dsr' => $dsr->load(['party', 'handler', 'evidence'])]);
    }

    public function requestUpdate(Request $request, DataSubjectRequest $dsr): RedirectResponse
    {
        $data = $request->validate([
            'status'   => ['required', Rule::in(['in_progress', 'completed', 'rejected'])],
            'outcome'  => ['required', 'string', 'max:5000'],
            'evidence' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,json,zip', 'max:20480'],
        ]);
        $this->consent->closeRequest($dsr, $data['status'], $data['outcome'], $request->user(), $request->file('evidence'));

        return redirect()->route('consent.requests.show', $dsr)->with('status', "{$dsr->number} updated.");
    }
}
