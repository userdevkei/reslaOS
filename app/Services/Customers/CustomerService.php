<?php

namespace App\Services\Customers;

use App\Models\Customer;
use App\Models\CustomerCreditRequest;
use App\Models\CustomerNote;
use App\Models\CustomerVehicle;
use App\Models\Party;
use App\Models\SalesOrder;
use App\Models\User;
use App\Services\Numbering\DocumentNumber;
use App\Services\Parties\PartyService;
use App\Services\Workflow\Flow;
use App\Services\Workflow\TaskService;
use App\Services\Workflow\WorkflowEngine;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * M011 customers. Identity on the shared Party (FND-02, duplicate check + merge); commercial terms here.
 * Credit limit/terms change only through an approved credit request (workflow 'credit_request').
 */
class CustomerService
{
    public const FIELDS = ['type', 'branch_id', 'account_manager_id', 'price_list_id', 'source', 'notes',
                           'consent_sms', 'consent_email', 'consent_whatsapp', 'consent_source'];

    public function __construct(private PartyService $parties) {}

    public function create(array $partyData, array $data, User $by, ?string $partyId = null, bool $confirmed = false): Customer
    {
        return DB::transaction(function () use ($partyData, $data, $by, $partyId, $confirmed) {
            if ($partyId) {
                $party = Party::where('status', '!=', 'merged')->findOrFail($partyId);
                if ($existing = Customer::where('party_id', $party->id)->first()) {
                    throw ValidationException::withMessages(['party_id' => "{$party->display_name} is already customer {$existing->code} — open that record instead."]);
                }
                $this->parties->update($party, array_filter($party->only(PartyService::FIELDS), fn ($v) => filled($v)) + $partyData);
            } else {
                $party = $this->parties->create($partyData, $by, ['customer'], $confirmed);
            }
            $this->parties->addRole($party, 'customer');

            $customer = Customer::create($this->columns($data) + $this->mirror($party->refresh()) + [
                'party_id' => $party->id, 'code' => DocumentNumber::code('CUS'), 'status' => 'active',
                'payment_mode' => 'cash', 'credit_days' => 0, 'credit_limit' => 0, 'created_by' => $by->id,
                'consent_updated_at' => now(),
            ]);
            app(\App\Services\Crm\ConsentService::class)->fromCustomerForm($customer, [], $by, $data['consent_source'] ?? null);   // M039 ledger
            Flow::event('customer.created', $customer, ['party_id' => $party->id]);

            return $customer;
        });
    }

    public function update(Customer $customer, array $partyData, array $data, ?User $by = null): Customer
    {
        return DB::transaction(function () use ($customer, $partyData, $data, $by) {
            $before = $customer->only(['consent_sms', 'consent_email', 'consent_whatsapp']);
            if ($partyData) {
                $this->parties->update($customer->party, $partyData);
            }
            $cols = $this->columns($data);
            foreach (['consent_sms', 'consent_email', 'consent_whatsapp'] as $c) {
                if (array_key_exists($c, $cols) && (bool) $cols[$c] !== (bool) $customer->{$c}) {
                    $cols['consent_updated_at'] = now();
                }
            }
            $customer->fill($cols + $this->mirror($customer->party->refresh()))->save();
            if ($by) {
                app(\App\Services\Crm\ConsentService::class)->fromCustomerForm($customer, $before, $by, $data['consent_source'] ?? null);   // M039 ledger
            }

            return $customer;
        });
    }

    public function mirror(Party $party): array
    {
        $primary = $party->contacts()->where('is_primary', true)->first();

        return ['name' => $party->display_name, 'kra_pin' => $party->kra_pin, 'phone' => $party->phone ?? $primary?->phone, 'email' => $party->email ?? $primary?->email];
    }

    public function syncFromParty(Party $party): void
    {
        Customer::where('party_id', $party->id)->get()->each(fn (Customer $c) => $c->fill($this->mirror($party))->save());
    }

    public function setStatus(Customer $customer, string $status, ?string $reason, User $by): void
    {
        if ($status !== 'active' && blank($reason)) {
            throw ValidationException::withMessages(['reason' => 'Say why the account is ' . str_replace('_', ' ', $status) . '.']);
        }
        $customer->forceFill(['status' => $status, 'status_reason' => $status === 'active' ? null : $reason])->save();
        Flow::event('customer.status_changed', $customer, ['status' => $status, 'reason' => $reason, 'by' => $by->id]);
    }

    /* ------------------------------ credit ------------------------------ */

    public function requestCredit(Customer $customer, float $limit, int $days, string $reason, User $by): CustomerCreditRequest
    {
        if ($customer->creditRequests()->where('status', 'pending')->exists()) {
            throw ValidationException::withMessages(['requested_limit' => 'A credit request is already waiting for approval.']);
        }

        return DB::transaction(function () use ($customer, $limit, $days, $reason, $by) {
            $request = CustomerCreditRequest::create([
                'number' => DocumentNumber::next('CRQ'), 'customer_id' => $customer->id,
                'current_limit' => $customer->credit_limit, 'current_days' => $customer->credit_days,
                'requested_limit' => round($limit, 2), 'requested_days' => $days, 'reason' => mb_substr($reason, 0, 500),
                'status' => 'draft', 'created_by' => $by->id,
            ]);
            app(WorkflowEngine::class)->apply($request, 'credit_request', 'submit', $by, $reason);

            return $request->refresh();
        });
    }

    /** Workflow hook (credit_request → approved): apply the approved limit and terms. */
    public function applyCredit(CustomerCreditRequest $request, User $user): void
    {
        $customer = Customer::lockForUpdate()->findOrFail($request->customer_id);
        $limit = (float) $request->requested_limit;
        $customer->forceFill([
            'credit_limit' => $limit, 'credit_days' => $limit > 0 ? $request->requested_days : 0, 'payment_mode' => $limit > 0 ? 'credit' : 'cash',
        ])->save();
        Flow::event('customer.credit_changed', $customer, ['request_id' => $request->id, 'limit' => $limit, 'days' => $request->requested_days]);
    }

    /** Open order value not yet delivered (until invoicing/receivables arrive with M009/M010). */
    public function exposure(Customer $customer, ?string $exceptOrderId = null): float
    {
        // Undelivered order value + unpaid invoices − money held on account (M009/M010).
        $orders = (float) SalesOrder::where('customer_id', $customer->id)->whereIn('status', ['pending_approval', 'confirmed'])
            ->when($exceptOrderId, fn ($q) => $q->whereKeyNot($exceptOrderId))
            ->with('lines')->get()
            ->sum(fn (SalesOrder $o) => $o->lines->sum(fn ($l) => $l->outstanding() * (float) $l->net_price * (1 + (float) $l->tax_rate / 100)));
        $invoices = (float) \App\Models\Invoice::open()->where('customer_id', $customer->id)->sum('balance');
        $credit = (float) \App\Models\Payment::where('customer_id', $customer->id)->where('status', 'posted')->sum('unallocated')
            + (float) \App\Models\Invoice::where('type', 'credit_note')->where('customer_id', $customer->id)->where('status', 'issued')->sum('balance');

        return round(max(0, $orders + $invoices - $credit), 2);
    }

    /* ------------------------------ vehicles & notes ------------------------------ */

    public function saveVehicle(Customer $customer, array $data, ?CustomerVehicle $vehicle = null): CustomerVehicle
    {
        $data['registration']      = filled($data['registration'] ?? null) ? strtoupper(trim($data['registration'])) : null;
        $data['registration_norm'] = CustomerVehicle::normaliseReg($data['registration']);
        $data['vin']               = filled($data['vin'] ?? null) ? strtoupper(trim($data['vin'])) : null;

        if ($data['registration_norm']) {
            $clash = CustomerVehicle::where('registration_norm', $data['registration_norm'])->where('is_active', true)
                ->when($vehicle, fn ($q) => $q->whereKeyNot($vehicle->id))->with('customer:id,code,name')->first();
            if ($clash && $clash->customer_id !== $customer->id) {
                throw ValidationException::withMessages(['registration' => "{$data['registration']} is already on {$clash->customer->code} {$clash->customer->name}. Mark it inactive there first (sold vehicle)."]);
            }
        }
        $vehicle ??= new CustomerVehicle(['customer_id' => $customer->id]);
        $vehicle->fill($data)->save();

        return $vehicle;
    }

    public function addNote(Customer $customer, array $data, User $by): CustomerNote
    {
        return DB::transaction(function () use ($customer, $data, $by) {
            $note = CustomerNote::create([
                'customer_id' => $customer->id, 'kind' => $data['kind'], 'body' => $data['body'],
                'next_action' => $data['next_action'] ?? null, 'next_action_at' => $data['next_action_at'] ?? null, 'created_by' => $by->id,
            ]);
            if (filled($note->next_action)) {
                $hours = $note->next_action_at ? max(1, (int) ceil(now()->diffInMinutes($note->next_action_at, false) / 60)) : null;
                $task  = app(TaskService::class)->open([
                    'type' => 'follow_up', 'title' => "{$note->next_action} — {$customer->name}", 'body' => mb_substr($note->body, 0, 300),
                    'subject' => $customer, 'url' => route('customers.show', [$customer, 'timeline']),
                    'assignee_id' => $customer->account_manager_id ?? $by->id, 'branch_id' => $customer->branch_id, 'due_hours' => $hours,
                ], $by);
                $note->forceFill(['task_id' => $task->id])->save();
            }

            return $note;
        });
    }

    private function columns(array $data): array
    {
        $out = array_intersect_key($data, array_flip(self::FIELDS));
        foreach (['consent_sms', 'consent_email', 'consent_whatsapp'] as $c) {
            if (array_key_exists($c, $out)) {
                $out[$c] = (bool) $out[$c];
            }
        }

        return $out;
    }
}
