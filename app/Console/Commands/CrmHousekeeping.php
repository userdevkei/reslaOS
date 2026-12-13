<?php

namespace App\Console\Commands;

use App\Models\OemOrderLine;
use App\Services\Crm\LeadService;
use App\Services\Crm\LostSaleService;
use App\Services\Workflow\Flow;
use Illuminate\Console\Command;

/**
 * Patch 4 scheduled checks:
 *  leads      — new leads past the first-contact SLA are escalated (M012); deferred leads due today re-activate (FR-04)
 *  restock    — lost sales with call-back permission whose part is now in stock → task (M027)
 *  oem        — distributor lines past their ETA → task for purchasing (M022)
 */
class CrmHousekeeping extends Command
{
    protected $signature = 'crm:housekeeping {check : leads|restock|oem}';

    protected $description = 'Lead SLA escalation, back-in-stock call-backs, overdue distributor ETAs';

    public function handle(LeadService $leads, LostSaleService $lost): int
    {
        $n = match ($this->argument('check')) {
            'leads'   => $leads->escalateUncontacted() + $leads->reactivateDeferred(),   // FR-04
            'restock' => $lost->notifyRestocked(),
            'oem'     => $this->overdueOem(),
            default   => -1,
        };
        if ($n < 0) {
            $this->error('Unknown check.');

            return self::INVALID;
        }
        $this->info("{$n} item(s) actioned.");

        return self::SUCCESS;
    }

    private function overdueOem(): int
    {
        $n = 0;
        OemOrderLine::with(['order.purchaseOrder', 'poLine.product'])->whereNotNull('eta')->where('eta', '<', today())
            ->whereNotIn('oem_status', ['shipped', 'cancelled'])->whereHas('order', fn ($q) => $q->whereNotIn('status', ['closed', 'cancelled']))->get()
            ->groupBy('oem_order_id')
            ->each(function ($lines) use (&$n) {
                $o = $lines->first()->order;
                if (\App\Models\Task::open()->where(['subject_type' => $o->getMorphClass(), 'subject_id' => $o->id, 'type' => 'follow_up'])->exists()) {
                    return;
                }
                Flow::task(['type' => 'follow_up', 'title' => "Chase Isuzu EA: {$lines->count()} line(s) past ETA on {$o->purchaseOrder->number}",
                    'body' => $lines->map(fn ($l) => ($l->poLine->product?->sku ?? '') . ' ETA ' . $l->eta->format('d M'))->implode("\n"),
                    'subject' => $o, 'url' => route('oem.show', $o), 'assignee_permission' => 'oem_orders.manage', 'priority' => 'high']);
                $n++;
            });

        return $n;
    }
}
