<?php

namespace App\Services\Portal;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PortalRequest;
use App\Models\PortalRequestLine;
use App\Models\Quotation;
use App\Models\QuotationAcceptance;
use App\Models\SalesOrder;
use App\Models\ServiceJob;
use App\Models\ServiceJobAuthorisation;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Numbering\DocumentNumber;
use App\Services\Sales\QuotationService;
use App\Services\Workflow\Flow;
use App\Services\Workshop\WorkshopService;
use App\Support\SystemUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Customer portal (E1.5 / FR-06). Every query here is filtered by customer_id: that filter IS the isolation (AT14).
 * Decisions a customer makes (quote lines, estimates) run through the same services as the back office, recorded
 * with channel/method "portal" and the signed-in person's name; the system user is the workflow actor so the
 * customer never needs a staff permission.
 */
class PortalService
{
    /** Quotation states a customer may see (drafts and internal approvals stay internal). */
    public const QUOTE_STATES = ['sent', 'partially_accepted', 'accepted', 'closed', 'declined', 'expired'];
    public const INVOICE_STATES = ['issued', 'partially_paid', 'paid'];

    public function __construct(private QuotationService $quotes, private WorkshopService $workshop) {}

    /* ---------------- scoped queries ---------------- */

    public function quotes(Customer $c): Builder
    {
        return Quotation::where('customer_id', $c->id)->whereIn('status', self::QUOTE_STATES);
    }

    public function orders(Customer $c): Builder
    {
        return SalesOrder::where('customer_id', $c->id);
    }

    public function invoices(Customer $c): Builder
    {
        return Invoice::where('customer_id', $c->id)->whereIn('status', self::INVOICE_STATES);
    }

    public function jobs(Customer $c): Builder
    {
        return ServiceJob::where('customer_id', $c->id)->where('status', '!=', 'cancelled');
    }

    public function requests(Customer $c): Builder
    {
        return PortalRequest::where('customer_id', $c->id);
    }

    public function dashboard(Customer $c): array
    {
        $open = (clone $this->invoices($c))->where('type', 'invoice')->where('balance', '>', 0);

        return [
            'quotes_waiting' => (clone $this->quotes($c))->whereIn('status', ['sent', 'partially_accepted'])->whereDate('valid_until', '>=', today())->count(),
            'orders_open'    => (clone $this->orders($c))->whereIn('status', ['draft', 'pending_approval', 'confirmed'])->count(),
            'balance'        => (float) (clone $open)->sum('balance'),
            'overdue'        => (float) (clone $open)->whereDate('due_date', '<', today())->sum('balance'),
            'jobs_on_site'   => (clone $this->jobs($c))->whereIn('status', ServiceJob::ON_SITE)->count(),
            'jobs_waiting'   => (clone $this->jobs($c))->where('status', 'awaiting_authorisation')->count(),
            'requests_open'  => (clone $this->requests($c))->whereIn('status', ['submitted', 'in_review'])->count(),
        ];
    }

    /* ---------------- quotation line approval ---------------- */

    /** @param array<string,string> $decisions line id => accepted|deferred|rejected|pending */
    public function acceptQuote(Quotation $quote, Customer $c, array $decisions, array $data, User $user): QuotationAcceptance
    {
        $this->own($quote->customer_id, $c);
        $acceptance = $this->quotes->accept($quote, $decisions, [
            'accepted_by_name' => $user->name, 'channel' => 'portal', 'reference' => 'Portal: ' . $user->email,
            'notes' => $data['notes'] ?? null, 'idempotency_key' => $data['idempotency_key'] ?? null, 'quantities' => $data['quantities'] ?? [],
        ], null, [
            'warehouse_id' => $quote->warehouse_id ?: Warehouse::where('is_active', true)->value('id'),
            'required_date' => $data['required_date'] ?? null, 'customer_reference' => $data['customer_reference'] ?? null,
            'delivery_address' => $data['delivery_address'] ?? null,
            'confirm' => false,   // staff confirm (credit, stock) — the order shows as awaiting confirmation
        ], SystemUser::get());

        $order = $acceptance->order;
        Flow::task(['type' => 'portal_acceptance', 'title' => "Confirm {$order->number}: {$c->name} accepted {$quote->reference()} in the portal",
            'subject' => $order, 'url' => route('orders.show', $order), 'assignee_permission' => 'orders.create',
            'branch_id' => $order->branch_id, 'priority' => 'high', 'due_hours' => 4, 'unique' => true], SystemUser::get());
        audit('portal.quote_accepted', "{$user->name} accepted lines of {$quote->reference()} in the portal → {$order->number}", $quote, [], [], ['user_id' => $user->id]);

        return $acceptance;
    }

    /* ---------------- workshop estimate ---------------- */

    public function authoriseJob(ServiceJob $job, Customer $c, array $lineIds, ?string $note, User $user): ServiceJobAuthorisation
    {
        $this->own($job->customer_id, $c);
        if ($job->status !== 'awaiting_authorisation') {
            throw ValidationException::withMessages(['lines' => 'This job is not waiting for your authorisation.']);
        }
        if (! $lineIds) {
            throw ValidationException::withMessages(['lines' => 'Tick at least one line to authorise, or call us to discuss the estimate.']);
        }

        $auth = $this->workshop->authorise($job, $lineIds, [
            'method' => 'portal', 'authorised_by_name' => $user->name, 'reference' => 'Portal: ' . $user->email, 'note' => $note,
        ], null, null, SystemUser::get());

        Flow::task(['type' => 'portal_authorised', 'title' => "{$job->number}: {$c->name} authorised the estimate in the portal (KES " . number_format((float) $auth->amount, 2) . ')',
            'subject' => $job, 'url' => route('workshop.jobs.show', $job), 'assignee_permission' => 'workshop.manage',
            'branch_id' => $job->branch_id, 'due_hours' => 2, 'unique' => true], SystemUser::get());
        audit('portal.estimate_authorised', "{$user->name} authorised {$job->number} in the portal", $job, [], [], ['user_id' => $user->id, 'amount' => $auth->amount]);

        return $auth;
    }

    /* ---------------- quote requests ---------------- */

    public function submitRequest(Customer $c, array $data, User $user): PortalRequest
    {
        if ($c->status === 'blocked') {
            throw ValidationException::withMessages(['lines' => 'Your account is on hold. Please contact us.']);
        }
        if (filled($data['customer_vehicle_id'] ?? null) && ! $c->vehicles()->whereKey($data['customer_vehicle_id'])->exists()) {
            throw ValidationException::withMessages(['customer_vehicle_id' => 'Choose one of your vehicles.']);
        }

        $req = DB::transaction(function () use ($c, $data, $user) {
            $req = PortalRequest::create([
                'number' => DocumentNumber::next('PRQ'), 'customer_id' => $c->id, 'user_id' => $user->id, 'branch_id' => $c->branch_id,
                'customer_vehicle_id' => $data['customer_vehicle_id'] ?? null, 'vehicle_text' => $data['vehicle_text'] ?? null,
                'needed_by' => $data['needed_by'] ?? null, 'notes' => $data['notes'] ?? null, 'status' => 'submitted',
            ]);
            foreach (array_values($data['lines']) as $i => $l) {
                PortalRequestLine::create(['portal_request_id' => $req->id, 'line_no' => $i + 1, 'part_number' => $l['part_number'] ?? null,
                    'description' => $l['description'], 'quantity' => $l['quantity']]);
            }

            return $req;
        });

        Flow::task(['type' => 'portal_request', 'title' => "Quote request {$req->number} from {$c->name}", 'body' => $req->lines()->pluck('description')->implode('; '),
            'subject' => $req, 'url' => route('portal-requests.show', $req), 'assignee_permission' => 'quotations.create',
            'branch_id' => $c->branch_id, 'priority' => 'high', 'due_hours' => 4, 'unique' => true], SystemUser::get());
        audit('portal.request_submitted', "{$user->name} requested a quotation ({$req->number})", $req);

        return $req;
    }

    public function cancelRequest(PortalRequest $req, Customer $c): void
    {
        $this->own($req->customer_id, $c);
        if ($req->status !== 'submitted') {
            throw ValidationException::withMessages(['request' => 'This request is already being handled — call us to change it.']);
        }
        $req->forceFill(['status' => 'cancelled', 'close_reason' => 'Cancelled by customer'])->save();
        Flow::done($req, 'portal_request', 'cancelled');
    }

    /** Back office: start a draft quotation for a request (lines are then priced on the normal quotation screen). */
    public function quoteRequest(PortalRequest $req, User $by): Quotation
    {
        if (! $req->isOpen()) {
            throw ValidationException::withMessages(['request' => 'This request is already ' . strtolower(PortalRequest::STATUSES[$req->status][0]) . '.']);
        }
        $customer = Customer::findOrFail($req->customer_id);
        $warehouse = Warehouse::where('is_active', true)->when($customer->branch_id, fn ($q, $b) => $q->orderByRaw('branch_id = ? DESC', [$b]))->orderBy('code')->firstOrFail();
        $asked = $req->lines()->get()->map(fn ($l) => "{$l->line_no}. " . ($l->part_number ? "[{$l->part_number}] " : '') . "{$l->description} × " . rtrim(rtrim(number_format((float) $l->quantity, 2), '0'), '.'))->implode("\n");

        return DB::transaction(function () use ($req, $customer, $warehouse, $asked, $by) {
            $quote = $this->quotes->create([
                'customer_id' => $customer->id, 'warehouse_id' => $warehouse->id, 'vehicle_id' => $req->customer_vehicle_id,
                'customer_reference' => $req->number, 'contact_name' => $req->user?->name,
                'internal_notes' => "Portal request {$req->number}" . ($req->vehicle_text ? " — vehicle: {$req->vehicle_text}" : '') . ($req->needed_by ? " — needed: {$req->needed_by}" : '')
                    . "\n{$asked}" . ($req->notes ? "\nCustomer note: {$req->notes}" : ''),
            ], $by);
            $req->forceFill(['status' => 'quoted', 'quotation_id' => $quote->id, 'handled_by' => $by->id])->save();
            Flow::done($req, 'portal_request', 'done', $by);
            audit('portal.request_quoted', "{$req->number} → draft {$quote->number}", $req);

            return $quote;
        });
    }

    public function closeRequest(PortalRequest $req, string $reason, User $by): void
    {
        if (! $req->isOpen()) {
            throw ValidationException::withMessages(['request' => 'Already closed.']);
        }
        $req->forceFill(['status' => 'closed', 'close_reason' => $reason, 'handled_by' => $by->id])->save();
        Flow::done($req, 'portal_request', 'done', $by, $reason);
        if ($req->user) {
            Flow::notify($req->user_id, "Your request {$req->number} was closed", $reason, route('portal.requests.show', $req));
        }
        audit('portal.request_closed', "{$req->number} closed: {$reason}", $req);
    }

    private function own(?string $customerId, Customer $c): void
    {
        abort_unless($customerId === $c->id, 404);
    }
}
