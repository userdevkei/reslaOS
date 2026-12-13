<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\Customer;
use App\Models\Party;
use App\Models\Quotation;
use App\Models\SalesOrder;
use App\Models\User;
use App\Services\Crm\ConsentService;
use App\Services\Crm\ThreadService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** M016 all-media customer thread. */
class ConversationController extends Controller
{
    public function __construct(private ThreadService $thread) {}

    public function index(Request $request): View
    {
        $filter = $request->query('filter', 'open');
        $q = trim((string) $request->query('q', ''));
        $list = Conversation::with(['party:id,display_name', 'assignee:id,first_name,last_name'])
            ->when($filter === 'open', fn ($w) => $w->where('status', 'open'))
            ->when($filter === 'mine', fn ($w) => $w->where('assigned_to', $request->user()->id)->where('status', 'open'))
            ->when($filter === 'unassigned', fn ($w) => $w->whereNull('assigned_to')->where('status', 'open'))
            ->when($filter === 'unread', fn ($w) => $w->where('unread', '>', 0))
            ->when($filter === 'unmatched', fn ($w) => $w->whereNull('party_id'))
            ->when($filter === 'closed', fn ($w) => $w->where('status', 'closed'))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('display_name', 'like', "%{$q}%")->orWhere('handle', 'like', "%{$q}%")->orWhere('last_preview', 'like', "%{$q}%")))
            ->orderByDesc('last_message_at')->paginate(40)->withQueryString();

        return view('conversations.index', ['list' => $list, 'filter' => $filter, 'q' => $q,
            'counts' => ['unread' => Conversation::where('unread', '>', 0)->count(), 'unmatched' => Conversation::whereNull('party_id')->where('status', 'open')->count(),
                         'mine' => Conversation::where('assigned_to', $request->user()->id)->where('status', 'open')->count()]]);
    }

    public function show(Request $request, Conversation $conversation, ConsentService $consent): View
    {
        $this->thread->markRead($conversation);
        $conversation->load(['party.contacts', 'assignee', 'lead']);
        $customer = $conversation->party_id ? Customer::where('party_id', $conversation->party_id)->first() : null;

        return view('conversations.show', [
            'c'         => $conversation,
            'messages'  => $conversation->messages()->with(['user:id,first_name,last_name', 'outbound:id,status,error', 'commChannel:id,kind,address'])->get(),
            'customer'  => $customer,
            'quotes'    => $customer ? Quotation::where('customer_id', $customer->id)->whereIn('status', ['draft', 'approved', 'sent', 'partially_accepted'])->latest()->limit(5)->get() : collect(),
            'orders'    => $customer ? SalesOrder::where('customer_id', $customer->id)->whereIn('status', ['draft', 'pending_approval', 'confirmed'])->latest()->limit(5)->get() : collect(),
            'consent'   => $conversation->party ? $consent->matrix($conversation->party)['marketing'] : null,
            'users'     => User::where('is_active', true)->orderBy('first_name')->get()->mapWithKeys(fn ($u) => [$u->id => $u->name]),
            'phone'     => $this->thread->defaultHandle($conversation, 'sms'),
            'email'     => $this->thread->defaultHandle($conversation, 'email'),
            'myMailbox' => $this->thread->mailboxOf($request->user()),
            'myWhatsApp' => $this->thread->whatsappNumberOf($request->user()),
            'myPhone'   => app(\App\Services\Comms\CallService::class)->agentPhone($request->user()),
        ]);
    }

    /** Poll: new messages since a timestamp (HTML fragment). */
    public function messages(Request $request, Conversation $conversation): Response
    {
        $after = $request->query('after');
        $messages = $conversation->messages()->with(['user:id,first_name,last_name', 'outbound:id,status,error', 'commChannel:id,kind,address'])
            ->when($after, fn ($q) => $q->where('occurred_at', '>', $after))->get();
        if ($messages->isNotEmpty()) {
            $this->thread->markRead($conversation);
        }

        return response()->view('conversations.partials.messages', ['messages' => $messages]);
    }

    public function send(Request $request, Conversation $conversation): RedirectResponse
    {
        $data = $request->validate([
            'channel'  => ['required', Rule::in(['whatsapp', 'sms', 'email', 'note', 'template'])],
            'body'     => ['required_unless:channel,template', 'nullable', 'string', 'max:4000'],
            'subject'  => ['nullable', 'string', 'max:190'],
            'template' => ['required_if:channel,template', 'nullable', 'string', 'max:120'],
            'language' => ['nullable', 'string', 'max:10'],
        ]);
        match ($data['channel']) {
            'note'     => $this->thread->logManual($conversation, 'note', 'internal', $data['body'], null, $request->user()),
            'template' => $this->thread->sendTemplate($conversation, $data['template'], $data['language'] ?? 'en', $request->user()),
            default    => $this->thread->send($conversation, $data['channel'], $data['body'], $request->user(), $data['subject'] ?? null),
        };
        if (! $conversation->assigned_to && $data['channel'] !== 'note') {
            $conversation->forceFill(['assigned_to' => $request->user()->id])->save();
        }

        return redirect()->route('conversations.show', $conversation)->with('status', $data['channel'] === 'note' ? 'Note added.' : 'Sent.');
    }

    /** Click-to-call (M016): rings the user's company phone, then connects the customer. */
    public function call(Request $request, Conversation $conversation, \App\Services\Comms\CallService $calls): RedirectResponse
    {
        $calls->start($conversation, $request->user());
        if (! $conversation->assigned_to) {
            $conversation->forceFill(['assigned_to' => $request->user()->id])->save();
        }

        return redirect()->route('conversations.show', $conversation)->with('status', 'Calling your company phone — answer it and the customer is dialled.');
    }

    public function log(Request $request, Conversation $conversation): RedirectResponse
    {
        $data = $request->validate([
            'type'      => ['required', Rule::in(['call', 'email_in'])],
            'direction' => ['required_if:type,call', 'nullable', Rule::in(['in', 'out'])],
            'outcome'   => ['required_if:type,call', 'nullable', Rule::in(array_keys(config('crm.conversations.call_outcomes')))],
            'minutes'   => ['nullable', 'integer', 'min:0', 'max:600'],
            'subject'   => ['nullable', 'string', 'max:190'],
            'body'      => ['required_if:type,email_in', 'nullable', 'string', 'max:10000'],
        ]);
        $data['type'] === 'call'
            ? $this->thread->logCall($conversation, $data['direction'], $data['outcome'], $data['minutes'] ?? null, $data['body'] ?? null, $request->user())
            : $this->thread->logManual($conversation, 'email', 'in', $data['body'], $data['subject'] ?? null, $request->user());

        return redirect()->route('conversations.show', $conversation)->with('status', 'Logged.');
    }

    public function assign(Request $request, Conversation $conversation): RedirectResponse
    {
        $data = $request->validate(['assigned_to' => ['nullable', Rule::exists('users', 'id')], 'status' => ['nullable', Rule::in(['open', 'closed'])]]);
        $conversation->fill(array_filter(['assigned_to' => $data['assigned_to'] ?? null, 'status' => $data['status'] ?? null], fn ($v) => $v !== null))->save();
        if (($data['assigned_to'] ?? null) && $data['assigned_to'] !== $request->user()->id) {
            \App\Services\Workflow\Flow::notify($data['assigned_to'], "Conversation assigned: {$conversation->display_name}", $conversation->last_preview, route('conversations.show', $conversation));
        }

        return back()->with('status', 'Updated.');
    }

    public function link(Request $request, Conversation $conversation): RedirectResponse
    {
        $partyId = $request->validate(['party_id' => ['nullable', Rule::exists('parties', 'id')], 'customer_id' => ['nullable', Rule::exists('customers', 'id')]]);
        $party = filled($partyId['customer_id'] ?? null) ? Customer::find($partyId['customer_id'])->party : (filled($partyId['party_id'] ?? null) ? Party::find($partyId['party_id']) : null);
        abort_unless($party, 422, 'Choose the customer.');
        $conversation = $this->thread->linkToParty($conversation, $party, $request->user());

        return redirect()->route('conversations.show', $conversation)->with('status', "Linked to {$party->display_name}.");
    }
}
