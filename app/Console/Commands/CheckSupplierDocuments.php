<?php

namespace App\Console\Commands;

use App\Models\SupplierDocument;
use App\Models\Task;
use App\Services\Workflow\Flow;
use Illuminate\Console\Command;

/**
 * M006: mark expired supplier documents and open reminder tasks (suppliers.manage) before expiry.
 */
class CheckSupplierDocuments extends Command
{
    protected $signature = 'suppliers:check-documents';

    protected $description = 'Expire supplier documents and remind about the ones expiring soon';

    public function handle(): int
    {
        $expired = 0;
        SupplierDocument::with('supplier')->whereIn('status', ['submitted', 'verified'])->whereDate('expires_on', '<', today())
            ->get()->each(function (SupplierDocument $d) use (&$expired) {
                $d->forceFill(['status' => 'expired'])->save();
                audit('supplier.document_expired', "{$d->getAuditLabel()} expired on {$d->expires_on->format('d M Y')}", $d->supplier, [], [], ['document_id' => $d->id]);
                Flow::event('supplier.document_expired', $d->supplier, ['document_id' => $d->id, 'type' => $d->type]);
                Flow::done($d, 'document_expiry', 'done', null, 'Expired');
                $this->openTask($d, "Expired: {$d->typeLabel()} — {$d->supplier->name}", 'high');
                $expired++;
            });

        $reminded = 0;
        $days = (int) config('suppliers.expiry_warning_days', 30);
        SupplierDocument::with('supplier')->whereIn('status', ['submitted', 'verified'])
            ->whereDate('expires_on', '>=', today())->whereDate('expires_on', '<=', today()->addDays($days))
            ->where(fn ($q) => $q->whereNull('reminded_at')->orWhere('reminded_at', '<', now()->subDays((int) config('suppliers.remind_every_days', 7))))
            ->whereHas('supplier', fn ($q) => $q->whereIn('status', ['approved', 'pending']))
            ->get()->each(function (SupplierDocument $d) use (&$reminded) {
                $this->openTask($d, "Renew {$d->typeLabel()} — {$d->supplier->name} (expires {$d->expires_on->format('d M Y')})", 'normal');
                $d->forceFill(['reminded_at' => now()])->save();
                $reminded++;
            });

        $this->info("{$expired} document(s) expired, {$reminded} reminder(s) sent.");

        return self::SUCCESS;
    }

    private function openTask(SupplierDocument $d, string $title, string $priority): void
    {
        // One open reminder per document.
        if (Task::open()->where(['subject_type' => $d->getMorphClass(), 'subject_id' => $d->id, 'type' => 'document_expiry'])->exists()) {
            return;
        }
        Flow::task(['type' => 'document_expiry', 'title' => $title, 'subject' => $d, 'priority' => $priority,
                    'url' => route('suppliers.show', [$d->supplier, 'documents']), 'assignee_permission' => 'suppliers.manage']);
    }
}
