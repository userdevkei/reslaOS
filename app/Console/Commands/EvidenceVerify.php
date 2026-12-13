<?php

namespace App\Console\Commands;

use App\Models\EvidenceFile;
use App\Services\Files\EvidenceService;
use Illuminate\Console\Command;

/** FND-05: re-hash every evidence file (or the oldest-checked batch) and alert on any mismatch or missing file. */
class EvidenceVerify extends Command
{
    protected $signature = 'evidence:verify {--limit=0 : Check at most N files (oldest check first); 0 = all}';

    protected $description = 'Check evidence files against their SHA-256 fingerprints';

    public function handle(EvidenceService $evidence): int
    {
        $counts = ['ok' => 0, 'mismatch' => 0, 'missing' => 0];
        $query  = EvidenceFile::query()->orderByRaw('verified_at IS NULL DESC')->orderBy('verified_at');
        if ($limit = (int) $this->option('limit')) {
            $query->limit($limit);
        }
        $query->lazyById(200)->each(function (EvidenceFile $f) use ($evidence, &$counts) {
            $counts[$evidence->verify($f)]++;
        });

        $bad = $counts['mismatch'] + $counts['missing'];
        $this->{$bad ? 'error' : 'info'}("Evidence: {$counts['ok']} ok, {$counts['mismatch']} tampered, {$counts['missing']} missing.");

        return $bad ? self::FAILURE : self::SUCCESS;
    }
}
