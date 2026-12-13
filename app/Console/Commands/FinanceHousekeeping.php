<?php

namespace App\Console\Commands;

use App\Jobs\TransmitInvoiceToEtims;
use App\Models\Invoice;
use App\Services\Finance\CollectionsService;
use App\Services\Finance\PaymentService;
use Illuminate\Console\Command;

class FinanceHousekeeping extends Command
{
    protected $signature = 'finance:housekeeping {job : mpesa | collections | etims | bank}';
    protected $description = 'M009/M010/M015: auto-receipt M-Pesa paybill payments, overdue follow-up and promises, eTIMS re-sends';

    public function handle(PaymentService $payments, CollectionsService $collections): int
    {
        $out = match ($this->argument('job')) {
            'mpesa'       => $payments->matchMpesa() . ' M-Pesa payment(s) receipted',
            'collections' => json_encode($collections->daily()),
            'etims'       => Invoice::whereIn('etims_status', ['pending', 'failed'])->whereNotIn('status', ['draft', 'pending', 'cancelled'])
                ->where('etims_attempts', '<', (int) config('finance.etims.max_attempts', 8))->where('updated_at', '<', now()->subMinutes(15))
                ->pluck('id')->each(fn ($id) => TransmitInvoiceToEtims::dispatch($id))->count() . ' invoice(s) re-queued for eTIMS',
            'bank'        => \App\Models\BankAccount::where('is_active', true)->get()->sum(fn ($a) => app(\App\Services\Finance\BankRecService::class)->autoMatch($a)) . ' statement line(s) matched',
            default       => null,
        };
        if ($out === null) {
            $this->error('Unknown job.');

            return self::FAILURE;
        }
        $this->info($out);

        return self::SUCCESS;
    }
}
