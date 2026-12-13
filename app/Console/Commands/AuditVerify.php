<?php

namespace App\Console\Commands;

use App\Services\Audit\AuditHasher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AuditVerify extends Command
{
    protected $signature = 'audit:verify';

    protected $description = 'Verify the audit log hash chain (detects edited, deleted or inserted entries)';

    public function handle(): int
    {
        $expectedSeq  = 1;
        $expectedPrev = AuditHasher::GENESIS;
        $count        = 0;

        $this->info('Verifying audit chain…');

        foreach (DB::table('audit_logs')->lazyById(1000, 'seq') as $row) {
            $seq = (int) $row->seq;

            if ($seq !== $expectedSeq) {
                $this->error("Gap: expected entry #{$expectedSeq}, found #{$seq}. Entries were removed.");
                return self::FAILURE;
            }
            if ($row->prev_hash !== $expectedPrev) {
                $this->error("Broken link at entry #{$seq}: previous-hash does not match entry #" . ($seq - 1) . '.');
                return self::FAILURE;
            }
            if (AuditHasher::hash($row) !== $row->hash) {
                $this->error("Entry #{$seq} (id {$row->id}) was modified after it was written.");
                return self::FAILURE;
            }

            $expectedPrev = $row->hash;
            $expectedSeq++;
            $count++;
        }

        $head = DB::table('audit_chain')->where('id', 'main')->first();
        if (! $head || (int) $head->last_seq !== $count || $head->last_hash !== $expectedPrev) {
            $this->error('Chain head does not match the last entry. Entries at the end may have been removed.');
            return self::FAILURE;
        }

        $this->info("OK — {$count} entries verified.");
        $this->line("Head: #{$count}  {$expectedPrev}");
        $this->line('Keep a dated copy of this head hash outside the server (email/ticket) to prove later that history was not rewritten.');

        return self::SUCCESS;
    }
}
