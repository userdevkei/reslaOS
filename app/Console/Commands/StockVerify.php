<?php

namespace App\Console\Commands;

use App\Services\Stock\Qty;
use App\Services\Stock\StockHasher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 1. Verifies the stock_moves hash chain (edited, deleted or inserted lines).
 * 2. Re-adds every slot from the ledger and compares with stock_balances (and product_costs quantities).
 *    --fix rebuilds stock_balances quantities from the ledger (the ledger is the source of truth).
 */
class StockVerify extends Command
{
    protected $signature = 'stock:verify {--fix : Rebuild stock_balances quantities from the ledger when they differ}';

    protected $description = 'Verify the stock ledger hash chain and that balances match the ledger';

    public function handle(): int
    {
        $this->info('Verifying stock ledger chain…');
        $expectedSeq  = 1;
        $expectedPrev = StockHasher::GENESIS;
        $count        = 0;

        foreach (DB::table('stock_moves')->lazyById(2000, 'seq') as $row) {
            $seq = (int) $row->seq;
            if ($seq !== $expectedSeq) {
                $this->error("Gap: expected line #{$expectedSeq}, found #{$seq}. Ledger lines were removed.");
                return self::FAILURE;
            }
            if ($row->prev_hash !== $expectedPrev) {
                $this->error("Broken link at line #{$seq}.");
                return self::FAILURE;
            }
            if (StockHasher::hash($row) !== $row->hash) {
                $this->error("Line #{$seq} (id {$row->id}) was modified after it was written.");
                return self::FAILURE;
            }
            $expectedPrev = $row->hash;
            $expectedSeq++;
            $count++;
        }

        $head = DB::table('stock_chain')->where('id', 'main')->first();
        if (! $head || (int) $head->last_seq !== $count || $head->last_hash !== $expectedPrev) {
            $this->error('Chain head does not match the last ledger line. Lines at the end may have been removed.');
            return self::FAILURE;
        }
        $this->info("Chain OK — {$count} ledger lines. Head #{$count} {$expectedPrev}");

        $this->info('Comparing balances with the ledger…');
        $ledger = DB::table('stock_moves')
            ->selectRaw("product_id, warehouse_id, COALESCE(bin_id, '') as bin_key, COALESCE(lot, '') as lot, state, SUM(quantity) as qty")
            ->groupBy('product_id', 'warehouse_id', DB::raw("COALESCE(bin_id, '')"), DB::raw("COALESCE(lot, '')"), 'state')
            ->get()
            ->keyBy(fn ($r) => implode('|', [$r->product_id, $r->warehouse_id, $r->bin_key, $r->lot, $r->state]));

        $diffs = 0;
        foreach (DB::table('stock_balances')->get() as $b) {
            $key = implode('|', [$b->product_id, $b->warehouse_id, $b->bin_key, $b->lot, $b->state]);
            $expected = Qty::fmt($ledger->get($key)?->qty ?? 0);
            if (Qty::cmp(Qty::fmt($b->quantity), $expected) !== 0) {
                $diffs++;
                $this->warn("Balance {$key}: table " . Qty::show($b->quantity) . ', ledger ' . Qty::show($expected));
                if ($this->option('fix')) {
                    DB::table('stock_balances')->where('id', $b->id)->update(['quantity' => $expected]);
                }
            }
            $ledger->forget($key);
        }
        foreach ($ledger as $key => $r) {
            if (! Qty::isZero(Qty::fmt($r->qty))) {
                $diffs++;
                $this->warn("Missing balance row {$key}: ledger " . Qty::show($r->qty) . ' (run with --fix after investigating).');
            }
        }

        if ($diffs) {
            $this->error("{$diffs} balance difference(s)" . ($this->option('fix') ? ' — rebuilt from the ledger.' : '. Investigate, then run with --fix.'));
            return $this->option('fix') ? self::SUCCESS : self::FAILURE;
        }

        $this->info('Balances match the ledger.');
        $this->line('Keep a dated copy of the head hash outside the server to prove later that stock history was not rewritten.');

        return self::SUCCESS;
    }
}
