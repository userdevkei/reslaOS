<?php

namespace App\Services\Crm;

use App\Models\AgentCommission;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\TaxClass;
use App\Services\Finance\InvoiceService;
use App\Models\Lead;
use App\Models\SalesAgent;
use App\Models\User;
use App\Models\VehicleDeal;
use App\Models\VehicleDealEvent;
use App\Services\Numbering\DocumentNumber;
use App\Services\Workflow\Flow;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * M024 vehicle sales: enquiry → qualified → quoted → allocation requested → allocated (chassis) → finance approved
 * → invoiced → handed over, with an agent (staff or external) per deal and commission on handover.
 * Commission: calculated automatically, approved by someone other than the agent, then marked paid with a reference.
 */
class VehicleSalesService
{
    public const ORDER = ['enquiry', 'qualified', 'quoted', 'allocation_requested', 'allocated', 'finance_approved', 'invoiced', 'handed_over'];

    public function open(array $data, User $by): VehicleDeal
    {
        return DB::transaction(function () use ($data, $by) {
            $lead = filled($data['lead_id'] ?? null) ? Lead::find($data['lead_id']) : null;
            $deal = VehicleDeal::create($this->fields($data) + [
                'number' => DocumentNumber::next('VEH'), 'lead_id' => $lead?->id, 'customer_id' => $data['customer_id'] ?? $lead?->customer_id,
                'agent_id' => $data['agent_id'] ?? $lead?->agent_id, 'branch_id' => $data['branch_id'] ?? $lead?->branch_id,
                'vehicle_model_id' => $data['vehicle_model_id'] ?? $lead?->vehicle_model_id, 'stage' => 'enquiry', 'created_by' => $by->id,
            ]);
            $this->event($deal, 'enquiry', 'Deal opened' . ($lead ? " from lead {$lead->number}" : ''), $by);
            if ($lead && $lead->stage === 'new') {
                app(LeadService::class)->moveStage($lead, 'qualified', $by, "Vehicle deal {$deal->number}");
            }

            return $deal;
        });
    }

    public function update(VehicleDeal $deal, array $data): void
    {
        $this->assertOpen($deal);
        $deal->fill($this->fields($data))->save();
    }

    /** Move to a stage. Data required by the stage is checked here (chassis for allocated, price for invoiced…). */
    public function advance(VehicleDeal $deal, string $stage, array $data, User $by): void
    {
        $this->assertOpen($deal);
        if (! array_key_exists($stage, config('crm.vehicles.stages'))) {
            throw ValidationException::withMessages(['stage' => 'Unknown stage.']);
        }
        $deal->fill(array_filter(array_intersect_key($data, array_flip(['quoted_price', 'final_price', 'allocation_ref', 'chassis_no', 'engine_no', 'registration', 'financier', 'expected_handover'])), fn ($v) => filled($v)));
        $need = match ($stage) {
            'quoted'               => ['quoted_price' => 'Enter the quoted price.'],
            'allocation_requested' => ['allocation_ref' => 'Enter the allocation / indent reference from the distributor.'],
            'allocated'            => ['chassis_no' => 'Enter the chassis number allocated.'],
            'finance_approved'     => $deal->finance_type === 'cash' ? [] : ['financier' => 'Enter the financier.'],
            'invoiced'             => ['final_price' => 'Enter the final selling price.', 'customer_id' => 'Link the customer before invoicing.', 'chassis_no' => 'Enter the chassis number — it goes on the tax invoice.'],
            'handed_over'          => ['final_price' => 'Enter the final selling price.', 'chassis_no' => 'Enter the chassis number.', 'customer_id' => 'Link the customer.'],
            'lost'                 => [],
            default                => [],
        };
        foreach ($need as $field => $message) {
            if (blank($deal->{$field})) {
                throw ValidationException::withMessages([$field => $message]);
            }
        }
        if ($stage === 'lost') {
            if (blank($data['note'] ?? null)) {
                throw ValidationException::withMessages(['note' => 'Say why the deal was lost.']);
            }
            $deal->lost_reason = mb_substr($data['note'], 0, 255);
        }

        DB::transaction(function () use ($deal, $stage, $data, $by) {
            $deal->stage = $stage;
            if ($stage === 'handed_over') {
                $deal->handed_over_at = now();
            }
            $deal->save();
            $this->event($deal, $stage, $data['note'] ?? null, $by);

            // Invoiced (or handed over without passing through it) → raise the tax invoice now.
            if (in_array($stage, ['invoiced', 'handed_over'], true) && ! $deal->invoice_id) {
                $this->raiseInvoice($deal, $by);
            }

            if ($stage === 'handed_over') {
                $this->accrueCommission($deal);
                if ($deal->lead && $deal->lead->isOpen()) {
                    app(LeadService::class)->win($deal->lead, $by, "Vehicle {$deal->chassis_no} handed over");
                }
            }
            if ($stage === 'lost' && $deal->lead && $deal->lead->isOpen()) {
                app(LeadService::class)->lose($deal->lead, 'other', $deal->lost_reason, $by);
            }
            Flow::event('vehicle_deal.' . $stage, $deal, ['agent_id' => $deal->agent_id]);
        });
    }

    /**
     * Tax invoice for the deal: one line per deal (quantity = units), final price per unit is VAT-inclusive.
     * Issued immediately → KRA eTIMS and emailed to the customer like any other invoice. Also used for deals that
     * reached Invoiced / Handed over before invoices were raised automatically.
     */
    public function raiseInvoice(VehicleDeal $deal, User $by): Invoice
    {
        if ($deal->invoice_id) {
            throw ValidationException::withMessages(['invoice' => 'This deal already has invoice ' . ($deal->invoice?->number ?? '') . '.']);
        }
        foreach (['customer_id' => 'Link the customer first.', 'final_price' => 'Enter the final selling price first.', 'chassis_no' => 'Enter the chassis number first.'] as $f => $m) {
            if (blank($deal->{$f})) {
                throw ValidationException::withMessages([$f => $m]);
            }
        }
        $customer = Customer::findOrFail($deal->customer_id);
        $tax = TaxClass::where('code', 'VAT16')->first() ?? TaxClass::where('is_default', true)->first();
        $rate = (float) ($tax?->rate ?? 16);
        $units = max(1, (int) $deal->quantity);
        $gross = (float) $deal->final_price;                       // per unit, incl. VAT
        $net = round($gross / (1 + $rate / 100), 4);
        $lineNet = round($net * $units, 2);
        $invoices = app(InvoiceService::class);
        $terms = $deal->finance_type === 'cash' ? 0 : ($customer->isCredit() ? (int) $customer->credit_days : (int) config('finance.invoicing.default_terms_days', 0));

        $desc = trim($deal->modelLabel() . ($deal->configuration ? ' — ' . $deal->configuration : '')
            . ' · Chassis ' . $deal->chassis_no . ($deal->engine_no ? ' · Engine ' . $deal->engine_no : '') . ($deal->registration ? ' · Reg ' . $deal->registration : ''));

        return DB::transaction(function () use ($deal, $by, $customer, $tax, $rate, $units, $net, $lineNet, $invoices, $terms, $desc) {
            $inv = Invoice::create([
                'number' => DocumentNumber::next('INV'), 'type' => 'invoice', 'customer_id' => $customer->id, 'vehicle_deal_id' => $deal->id,
                'branch_id' => $deal->branch_id ?? $customer->branch_id, 'invoice_date' => today(), 'due_date' => today()->addDays($terms),
                'currency' => 'KES', 'status' => 'draft', 'customer_name' => $customer->name, 'customer_pin' => $customer->kra_pin,
                'customer_reference' => $deal->number . ($deal->financier ? ' · financed by ' . $deal->financier : ''), 'created_by' => $by->id,
            ]);
            InvoiceLine::create(['invoice_id' => $inv->id, 'line_no' => 1, 'product_id' => null, 'description' => mb_substr($desc, 0, 255),
                'quantity' => $units, 'unit' => 'UNIT', 'unit_price' => $net, 'tax_class_id' => $tax?->id, 'tax_rate' => $rate,
                'etims_tax_code' => $invoices->taxCode($tax, $rate), 'line_total' => $lineNet, 'tax_amount' => round($lineNet * $rate / 100, 2)]);
            $invoices->totals($inv);
            $invoices->issue($inv, $by);
            $deal->forceFill(['invoice_id' => $inv->id])->save();
            $this->event($deal, $deal->stage, "Tax invoice {$inv->number} raised — KES " . number_format((float) $inv->fresh()->total, 2), $by);
            audit('vehicle_deal.invoiced', "Invoice {$inv->number} raised for {$deal->number}", $deal, [], ['invoice' => $inv->number]);

            return $inv->refresh();
        });
    }

    public function accrueCommission(VehicleDeal $deal): ?AgentCommission
    {
        $agent = $deal->agent;
        if (! $agent || (float) $agent->commission_value <= 0 || $deal->commission()->exists()) {
            return null;
        }
        $base = round((float) $deal->final_price * max(1, $deal->quantity), 2);
        $amount = $agent->commission_type === 'percent' ? round($base * (float) $agent->commission_value / 100, 2) : round((float) $agent->commission_value * max(1, $deal->quantity), 2);
        $c = AgentCommission::create(['agent_id' => $agent->id, 'vehicle_deal_id' => $deal->id, 'base_amount' => $base, 'amount' => $amount,
            'basis' => $agent->commissionLabel() . ' × ' . max(1, $deal->quantity), 'status' => 'pending']);
        app(\App\Services\Workflow\TaskService::class)->open(['type' => 'approval', 'title' => "Approve commission KES " . number_format($amount, 2) . " — {$agent->name} ({$deal->number})",
            'subject' => $c, 'url' => route('vehicles.commissions'), 'assignee_permission' => 'vehicles.commission_approve', 'amount' => $amount]);

        return $c;
    }

    public function approveCommission(AgentCommission $c, User $by): void
    {
        if ($c->status !== 'pending') {
            throw ValidationException::withMessages(['commission' => 'Only pending commissions can be approved.']);
        }
        if (! $by->is_platform_admin && $c->agent->user_id === $by->id) {
            throw ValidationException::withMessages(['commission' => 'You cannot approve your own commission.']);
        }
        $c->forceFill(['status' => 'approved', 'approved_by' => $by->id, 'approved_at' => now()])->save();
        Flow::done($c, null, 'done', $by, 'Approved');
    }

    public function payCommission(AgentCommission $c, string $reference, User $by): void
    {
        if ($c->status !== 'approved') {
            throw ValidationException::withMessages(['commission' => 'Approve the commission before paying it.']);
        }
        $c->forceFill(['status' => 'paid', 'paid_reference' => mb_substr($reference, 0, 120), 'paid_at' => now(), 'paid_by' => $by->id])->save();
        Flow::event('agent_commission.paid', $c, ['amount' => (float) $c->amount]);
    }

    public function saveAgent(array $data, ?SalesAgent $agent, User $by): SalesAgent
    {
        $agent ??= new SalesAgent(['code' => DocumentNumber::code('AGT', 4), 'created_by' => $by->id]);
        if (($data['type'] ?? 'internal') === 'internal' && filled($data['user_id'] ?? null)) {
            $u = User::find($data['user_id']);
            $data += ['name' => $u?->name, 'email' => $u?->email, 'phone' => $u?->phone];
            $data['name'] = $data['name'] ?: $u?->name;
        }
        $agent->fill(array_intersect_key($data, array_flip(['type', 'user_id', 'party_id', 'name', 'phone', 'email', 'region', 'commission_type', 'commission_value', 'is_active'])))->save();

        return $agent;
    }

    private function event(VehicleDeal $deal, string $stage, ?string $note, User $by): void
    {
        VehicleDealEvent::create(['vehicle_deal_id' => $deal->id, 'stage' => $stage, 'note' => $note ? mb_substr($note, 0, 500) : null, 'user_id' => $by->id, 'created_at' => now()->format('Y-m-d H:i:s.u')]);
    }

    private function fields(array $d): array
    {
        return array_intersect_key($d, array_flip(['customer_id', 'agent_id', 'branch_id', 'vehicle_model_id', 'configuration', 'quantity', 'finance_type', 'financier',
                                                    'trade_in', 'budget', 'quoted_price', 'expected_handover', 'notes']));
    }

    private function assertOpen(VehicleDeal $deal): void
    {
        if (in_array($deal->stage, ['handed_over', 'lost'], true)) {
            throw ValidationException::withMessages(['deal' => "{$deal->number} is closed."]);
        }
    }
}
