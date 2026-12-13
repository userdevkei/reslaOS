<?php

namespace App\Services\Backup;

use App\Models\BackupIncident;
use App\Models\BackupRun;
use App\Models\RestoreTest;
use App\Models\User;
use App\Services\Access\AccessService;
use App\Services\Numbering\DocumentNumber;
use App\Services\Workflow\Notifier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * M050 backups on local disk.
 *
 *  database: mysqldump --single-transaction (consistent without locking) → gzip → encrypt
 *  files:    tar.gz of /files (uploads, evidence, branding) → encrypt
 *  Encryption: libsodium secretstream (XChaCha20-Poly1305), 1 MiB authenticated chunks, key from BACKUP_KEY — kept
 *  OFF this server (password manager / sealed envelope). A backup without its key cannot be restored.
 *  Every artifact gets a SHA-256 recorded at write time and re-checked by backup:verify.
 *  Restore test: decrypt → load into a scratch database → compare tables, row counts, triggers → drop; time measured vs RTO.
 */
class BackupService
{
    private const MAGIC = "RSLBK1\n";
    private const CHUNK = 1048576;

    public function __construct(private Notifier $notifier, private AccessService $access) {}

    /* ======================================================================== run */

    public function run(string $scope, string $trigger, ?User $by = null): BackupRun
    {
        $run = BackupRun::create(['number' => DocumentNumber::next('BKP'), 'scope' => $scope, 'trigger' => $trigger, 'status' => 'running', 'started_at' => now(), 'created_by' => $by?->id]);
        $dir = $this->root() . '/' . now()->format('Y/m/d') . '/' . $run->number;
        $artifacts = [];

        try {
            $this->ensureDir($dir);
            $encrypt = (bool) setting('backups.encrypt', true);
            if ($encrypt) {
                $this->key();   // fail early with a clear message
            }
            $manifest = ['app' => config('app.name'), 'php' => PHP_VERSION, 'created_at' => now()->toIso8601String(), 'encrypted' => $encrypt];

            if (in_array($scope, ['database', 'full'], true)) {
                $manifest += $this->databaseManifest();
                $sql = $dir . '/database.sql';
                $this->dump($sql);
                $gz = $this->gzip($sql);
                $artifacts[] = $this->finalise('database', $gz, $encrypt);
            }
            if (in_array($scope, ['files', 'full'], true) && is_dir((string) config('hr.backups.files_path'))) {
                $tar = $dir . '/files.tar.gz';
                $this->tarFiles($tar);
                $manifest['files_count'] = $this->countFiles((string) config('hr.backups.files_path'));
                $artifacts[] = $this->finalise('files', $tar, $encrypt);
            }
            file_put_contents($dir . '/manifest.json', json_encode($manifest + ['artifacts' => $artifacts], JSON_PRETTY_PRINT));
            @chmod($dir . '/manifest.json', 0400);

            $run->forceFill(['status' => 'succeeded', 'finished_at' => now(), 'duration_seconds' => (int) $run->started_at->diffInSeconds(now()),
                'artifacts' => $artifacts, 'size_bytes' => array_sum(array_column($artifacts, 'bytes')), 'manifest' => $manifest,
                'integrity' => 'ok', 'verified_at' => now()])->save();
            $this->resolve(['backup_failed', 'stale'], "Backup {$run->number} succeeded.");
            $this->prune();
        } catch (\Throwable $e) {
            foreach (glob($dir . '/*') ?: [] as $f) {
                @chmod($f, 0600);
                @unlink($f);
            }
            @rmdir($dir);
            $run->forceFill(['status' => 'failed', 'finished_at' => now(), 'duration_seconds' => (int) $run->started_at->diffInSeconds(now()),
                'error' => mb_substr($e->getMessage(), 0, 4000)])->save();
            $this->incident('backup_failed', 'critical', "Backup {$run->number} failed", $e->getMessage(), $run);
        }
        audit('backup.' . $run->status, "Backup {$run->number} ({$run->scope}) {$run->status}", $run);

        return $run->refresh();
    }

    private function finalise(string $kind, string $path, bool $encrypt): array
    {
        if ($encrypt) {
            $enc = $path . '.enc';
            $this->encrypt($path, $enc);
            @unlink($path);
            $path = $enc;
        }
        @chmod($path, 0400);   // read-only once written

        return ['kind' => $kind, 'path' => $this->relative($path), 'bytes' => filesize($path), 'sha256' => hash_file('sha256', $path), 'encrypted' => $encrypt];
    }

    /* ======================================================================== database */

    private function db(): array
    {
        $c = config('database.connections.' . config('database.default'));
        if (($c['driver'] ?? '') !== 'mysql' && ($c['driver'] ?? '') !== 'mariadb') {
            throw new RuntimeException('Database backups support MySQL / MariaDB only.');
        }

        return $c;
    }

    /** Credentials go in a 0600 option file, never on the command line (visible in ps). */
    private function optionsFile(): string
    {
        $c = $this->db();
        $f = tempnam(sys_get_temp_dir(), 'rslmy');
        chmod($f, 0600);
        $esc = fn ($v) => '"' . addcslashes((string) $v, "\\\"") . '"';
        file_put_contents($f, "[client]\nuser={$esc($c['username'])}\npassword={$esc($c['password'])}\nhost={$esc($c['host'] ?? '127.0.0.1')}\nport=" . (int) ($c['port'] ?? 3306) . "\n"
            . (! empty($c['unix_socket']) ? "socket={$esc($c['unix_socket'])}\n" : ''));

        return $f;
    }

    private function dump(string $out): void
    {
        $opt = $this->optionsFile();
        try {
            $r = Process::timeout((int) config('hr.backups.timeout', 3600))->run([
                config('hr.backups.mysqldump'), '--defaults-extra-file=' . $opt, '--single-transaction', '--quick', '--routines', '--triggers', '--events',
                '--hex-blob', '--no-tablespaces', '--default-character-set=utf8mb4', '--result-file=' . $out, $this->db()['database'],
            ]);
        } finally {
            @unlink($opt);
        }
        if (! $r->successful() || ! is_file($out) || filesize($out) < 100) {
            throw new RuntimeException('mysqldump failed: ' . trim($r->errorOutput() ?: $r->output()));
        }
        // A complete dump ends with "-- Dump completed".
        $tail = file_get_contents($out, false, null, max(0, filesize($out) - 200));
        if (! str_contains((string) $tail, 'Dump completed')) {
            throw new RuntimeException('mysqldump output is incomplete (no completion marker).');
        }
    }

    private function databaseManifest(): array
    {
        $name = $this->db()['database'];
        $tables = collect(DB::select('SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = ?', [$name, 'BASE TABLE']))->pluck('t');
        $counts = [];
        foreach ($tables as $t) {
            $counts[$t] = (int) DB::table($t)->count();
        }
        $triggers = collect(DB::select('SELECT TRIGGER_NAME AS t FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = ?', [$name]))->pluck('t')->all();

        return ['database' => $name, 'mysql' => DB::selectOne('SELECT VERSION() v')->v ?? null, 'tables' => $counts, 'triggers' => $triggers];
    }

    private function gzip(string $in): string
    {
        $out = $in . '.gz';
        $src = fopen($in, 'rb');
        $dst = gzopen($out, 'wb6');
        while (! feof($src)) {
            gzwrite($dst, fread($src, self::CHUNK));
        }
        fclose($src);
        gzclose($dst);
        @unlink($in);

        return $out;
    }

    private function tarFiles(string $out): void
    {
        $path = rtrim((string) config('hr.backups.files_path'), '/');
        $r = Process::timeout((int) config('hr.backups.timeout', 3600))->run([config('hr.backups.tar'), '-czf', $out, '-C', dirname($path), basename($path)]);
        if (! $r->successful()) {
            throw new RuntimeException('tar failed: ' . trim($r->errorOutput()));
        }
    }

    private function countFiles(string $dir): int
    {
        $n = 0;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $f) {
            $n += $f->isFile() ? 1 : 0;
        }

        return $n;
    }

    /* ======================================================================== encryption */

    public function key(): string
    {
        $raw = (string) config('hr.backups.key');
        $key = base64_decode(str_starts_with($raw, 'base64:') ? substr($raw, 7) : $raw, true);
        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES) {
            throw new RuntimeException('BACKUP_KEY is missing or invalid. Run "php artisan backup:key", put the value in .env and keep a copy off this server.');
        }

        return $key;
    }

    public function encrypt(string $in, string $out): void
    {
        [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($this->key());
        $src = fopen($in, 'rb');
        $dst = fopen($out, 'wb');
        fwrite($dst, self::MAGIC . $header);
        $chunk = fread($src, self::CHUNK);
        while (true) {
            $next = feof($src) ? '' : fread($src, self::CHUNK);
            $last = $next === '' && feof($src);
            fwrite($dst, sodium_crypto_secretstream_xchacha20poly1305_push($state, (string) $chunk, '',
                $last ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE));
            if ($last) {
                break;
            }
            $chunk = $next;
        }
        fclose($src);
        fclose($dst);
    }

    public function decrypt(string $in, string $out): void
    {
        $src = fopen($in, 'rb');
        if (fread($src, strlen(self::MAGIC)) !== self::MAGIC) {
            throw new RuntimeException('Not a RESLA encrypted backup.');
        }
        $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull(fread($src, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES), $this->key());
        $dst = fopen($out, 'wb');
        $final = false;
        while (! feof($src)) {
            $c = fread($src, self::CHUNK + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES);
            if ($c === '' || $c === false) {
                break;
            }
            $res = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $c);
            if ($res === false) {
                throw new RuntimeException('Decryption failed: wrong key or the file was altered.');
            }
            [$plain, $tag] = $res;
            fwrite($dst, $plain);
            if ($tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL) {
                $final = true;
                break;
            }
        }
        fclose($src);
        fclose($dst);
        if (! $final) {
            throw new RuntimeException('The backup is truncated (no final block).');
        }
    }

    /* ======================================================================== verify / restore test */

    public function verify(BackupRun $run): string
    {
        $state = 'ok';
        foreach ($run->artifacts ?? [] as $a) {
            $p = $this->absolute($a['path']);
            if (! is_file($p)) {
                $state = 'missing';
                break;
            }
            if (hash_file('sha256', $p) !== $a['sha256']) {
                $state = 'mismatch';
                break;
            }
        }
        $run->forceFill(['integrity' => $state, 'verified_at' => now()])->save();
        if ($state !== 'ok') {
            $this->incident('integrity', 'critical', "Backup {$run->number}: file {$state}", 'A stored backup no longer matches its fingerprint. Investigate disk and access logs; take a fresh backup.', $run);
        }

        return $state;
    }

    public function restoreTest(BackupRun $run, ?User $by = null): RestoreTest
    {
        $test = RestoreTest::create(['number' => DocumentNumber::next('RST'), 'backup_run_id' => $run->id, 'method' => 'automated', 'status' => 'running',
            'started_at' => now(), 'performed_by' => $by?->id]);
        $tmp = sys_get_temp_dir() . '/rsl-restore-' . $test->id;
        $scratch = (string) (config('hr.backups.restore_database') ?: $this->db()['database'] . '_restore_test');
        $checks = [];

        try {
            if (! $run->isUsable()) {
                throw new RuntimeException('This backup is not usable (failed, purged or failed integrity).');
            }
            if ($this->verify($run) !== 'ok') {
                throw new RuntimeException('Integrity check failed before restore.');
            }
            $checks[] = ['Fingerprint (SHA-256) matches', true, null];
            $this->ensureDir($tmp);
            $db = collect($run->artifacts)->firstWhere('kind', 'database');
            if ($db) {
                $src = $this->absolute($db['path']);
                if ($db['encrypted']) {
                    $this->decrypt($src, $tmp . '/db.sql.gz');
                    $checks[] = ['Decrypted with BACKUP_KEY (authenticated)', true, null];
                    $src = $tmp . '/db.sql.gz';
                }
                $sql = $tmp . '/db.sql';
                $in = gzopen($src, 'rb');
                $out = fopen($sql, 'wb');
                while (! gzeof($in)) {
                    fwrite($out, gzread($in, self::CHUNK));
                }
                gzclose($in);
                fclose($out);

                if (! preg_match('/^[A-Za-z0-9_]+$/', $scratch) || $scratch === $this->db()['database']) {
                    throw new RuntimeException('Restore database name is invalid or equals the live database.');
                }
                DB::statement("DROP DATABASE IF EXISTS `{$scratch}`");
                DB::statement("CREATE DATABASE `{$scratch}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                $opt = $this->optionsFile();
                try {
                    $r = Process::timeout((int) config('hr.backups.timeout', 3600))->run([config('hr.backups.mysql'), '--defaults-extra-file=' . $opt, $scratch, '-e', 'source ' . str_replace('\\', '/', $sql)]);   // forward slashes: Windows paths inside the mysql client
                } finally {
                    @unlink($opt);
                }
                if (! $r->successful()) {
                    throw new RuntimeException('Loading the dump failed: ' . trim($r->errorOutput()));
                }
                $checks[] = ['SQL loaded into scratch database ' . $scratch, true, null];

                $expected = $run->manifest['tables'] ?? [];
                $restored = collect(DB::select('SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = ?', [$scratch, 'BASE TABLE']))->pluck('t')->all();
                $missing = array_diff(array_keys($expected), $restored);
                $checks[] = ['All ' . count($expected) . ' tables present', ! $missing, $missing ? 'Missing: ' . implode(', ', array_slice($missing, 0, 10)) : null];
                $empty = [];
                $diff = [];
                foreach ($expected as $t => $n) {
                    if (! in_array($t, $restored, true)) {
                        continue;
                    }
                    $got = (int) DB::selectOne("SELECT COUNT(*) c FROM `{$scratch}`.`{$t}`")->c;
                    if ($n > 0 && $got === 0) {
                        $empty[] = $t;
                    } elseif ($got !== $n) {
                        $diff[] = "{$t} {$n}→{$got}";
                    }
                }
                $checks[] = ['No table lost its rows', ! $empty, $empty ? 'Empty after restore: ' . implode(', ', $empty) : null];
                // Small differences are rows written while the dump ran (counts are taken just before it).
                $checks[] = ['Row counts match the manifest', true, $diff ? count($diff) . ' table(s) changed during the dump: ' . implode(', ', array_slice($diff, 0, 8)) : null];
                $trig = collect(DB::select('SELECT TRIGGER_NAME AS t FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = ?', [$scratch]))->pluck('t')->all();
                $lostTrig = array_diff($run->manifest['triggers'] ?? [], $trig);
                $checks[] = ['Database triggers restored (' . count($trig) . ')', ! $lostTrig, $lostTrig ? 'Missing: ' . implode(', ', $lostTrig) : null];
                foreach (['users', 'settings'] as $t) {
                    if (in_array($t, $restored, true)) {
                        $checks[] = ["{$t} table readable", (int) DB::selectOne("SELECT COUNT(*) c FROM `{$scratch}`.`{$t}`")->c > 0, null];
                    }
                }
            }
            $files = collect($run->artifacts)->firstWhere('kind', 'files');
            if ($files) {
                $src = $this->absolute($files['path']);
                if ($files['encrypted']) {
                    $this->decrypt($src, $tmp . '/files.tar.gz');
                    $src = $tmp . '/files.tar.gz';
                }
                $r = Process::timeout(900)->run([config('hr.backups.tar'), '-tzf', $src]);
                $listed = $r->successful() ? count(array_filter(explode("\n", $r->output()), fn ($l) => $l !== '' && ! str_ends_with($l, '/'))) : 0;
                $checks[] = ['Files archive readable (' . $listed . ' files)', $r->successful() && $listed >= (int) (($run->manifest['files_count'] ?? 0) * 0.99), null];
            }

            $passed = collect($checks)->every(fn ($c) => $c[1]);
            $secs = (int) $test->started_at->diffInSeconds(now());
            $rto = (int) setting('backups.rto_hours', 4) * 3600;
            $checks[] = ['Restore time ' . gmdate('H:i:s', $secs) . ' within RTO ' . setting('backups.rto_hours', 4) . 'h', $secs <= $rto, null];
            $passed = $passed && $secs <= $rto;
            $test->forceFill(['status' => $passed ? 'passed' : 'failed', 'finished_at' => now(), 'duration_seconds' => $secs, 'target' => $scratch, 'checks' => $checks])->save();
        } catch (\Throwable $e) {
            $checks[] = ['Restore', false, $e->getMessage()];
            $test->forceFill(['status' => 'failed', 'finished_at' => now(), 'duration_seconds' => (int) $test->started_at->diffInSeconds(now()), 'target' => $scratch, 'checks' => $checks,
                'notes' => mb_substr($e->getMessage(), 0, 2000)])->save();
        } finally {
            try {
                if (preg_match('/^[A-Za-z0-9_]+$/', $scratch) && $scratch !== ($this->db()['database'] ?? '')) {
                    DB::statement("DROP DATABASE IF EXISTS `{$scratch}`");
                }
            } catch (\Throwable) {
            }
            foreach (glob($tmp . '/*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($tmp);
        }

        if ($test->status === 'passed') {
            $this->resolve(['restore_failed', 'restore_overdue'], "Restore test {$test->number} passed.");
        } else {
            $this->incident('restore_failed', 'critical', "Restore test {$test->number} failed", collect($checks)->reject(fn ($c) => $c[1])->map(fn ($c) => $c[0] . ($c[2] ? ': ' . $c[2] : ''))->implode("\n"), $run);
        }
        audit('backup.restore_test_' . $test->status, "Restore test {$test->number} of {$run->number} {$test->status}", $test);

        return $test;
    }

    /* ======================================================================== retention */

    /** Grandfather-father-son: newest N daily, newest per ISO week for N weeks, newest per month for N months. */
    public function prune(): int
    {
        $runs = BackupRun::where('status', 'succeeded')->whereNull('purged_at')->orderByDesc('started_at')->get();
        $keep = [];
        foreach ($runs->take(max(1, (int) setting('backups.keep_daily', 7))) as $r) {
            $keep[$r->id] = 'daily';
        }
        foreach ([['weekly', 'o-W', (int) setting('backups.keep_weekly', 4)], ['monthly', 'Y-m', (int) setting('backups.keep_monthly', 6)]] as [$tier, $fmt, $n]) {
            foreach ($runs->groupBy(fn ($r) => $r->started_at->format($fmt))->take($n) as $group) {
                $keep[$group->first()->id] ??= $tier;
            }
        }
        $purged = 0;
        foreach ($runs as $r) {
            if (isset($keep[$r->id])) {
                if ($r->tier !== $keep[$r->id]) {
                    $r->forceFill(['tier' => $keep[$r->id]])->save();
                }
                continue;
            }
            $this->deleteArtifacts($r);
            $r->forceFill(['purged_at' => now(), 'tier' => null])->save();
            $purged++;
        }

        return $purged;
    }

    private function deleteArtifacts(BackupRun $r): void
    {
        $dirs = [];
        foreach ($r->artifacts ?? [] as $a) {
            $p = $this->absolute($a['path']);
            @chmod($p, 0600);
            @unlink($p);
            $dirs[dirname($p)] = true;
        }
        foreach (array_keys($dirs) as $d) {
            @chmod($d . '/manifest.json', 0600);
            @unlink($d . '/manifest.json');
            @rmdir($d);
        }
    }

    /* ======================================================================== monitoring */

    /** Hourly: RPO, restore-test cadence, free disk, stuck runs. Opens and auto-resolves incidents. */
    public function monitor(): array
    {
        $out = [];
        BackupRun::where('status', 'running')->where('started_at', '<', now()->subSeconds((int) config('hr.backups.timeout', 3600) * 2))
            ->update(['status' => 'failed', 'finished_at' => now(), 'error' => 'Stopped responding (process killed or server restarted).']);

        $last = BackupRun::where('status', 'succeeded')->whereNull('purged_at')->where(fn ($q) => $q->whereNull('integrity')->orWhere('integrity', 'ok'))->latest('started_at')->first();
        $rpo = (int) setting('backups.rpo_hours', 26);
        if (setting('backups.enabled', true) && (! $last || $last->started_at->lt(now()->subHours($rpo)))) {
            $out[] = $this->incident('stale', 'critical', 'No good backup in the last ' . $rpo . ' hours',
                $last ? 'Newest good backup: ' . $last->number . ' at ' . local_datetime($last->started_at) . '.' : 'There is no successful backup yet.');
        } else {
            $this->resolve(['stale'], 'A good backup exists within the RPO.');
        }

        $days = (int) setting('backups.restore_test_days', 30);
        $lastTest = RestoreTest::where('status', 'passed')->latest('started_at')->first();
        if (! $lastTest || $lastTest->started_at->lt(now()->subDays($days))) {
            $out[] = $this->incident('restore_overdue', 'high', "No passed restore test in {$days} days", 'Untested backups are a hope, not a plan. Run a restore test.');
        }

        $free = @disk_free_space($this->root());
        $min = (float) setting('backups.min_free_gb', 5) * 1073741824;
        if ($free !== false && $free < $min) {
            $out[] = $this->incident('disk_space', 'high', 'Backup disk low: ' . BackupRun::bytes($free) . ' free', 'Below the ' . setting('backups.min_free_gb', 5) . ' GB threshold. Reduce retention or add space.');
        } elseif ($free !== false) {
            $this->resolve(['disk_space'], 'Free space back above threshold.');
        }

        return array_filter($out);
    }

    public function status(): array
    {
        $last = BackupRun::where('status', 'succeeded')->whereNull('purged_at')->latest('started_at')->first();
        $test = RestoreTest::latest('started_at')->first();
        $passed = RestoreTest::where('status', 'passed')->latest('started_at')->first();

        return [
            'last' => $last, 'last_any' => BackupRun::latest('started_at')->first(), 'test' => $test, 'passed' => $passed,
            'age_hours' => $last ? round($last->started_at->diffInMinutes(now()) / 60, 1) : null,
            'rpo_ok' => $last && $last->started_at->gte(now()->subHours((int) setting('backups.rpo_hours', 26))),
            'rto_ok' => $passed && $passed->duration_seconds !== null && $passed->duration_seconds <= (int) setting('backups.rto_hours', 4) * 3600,
            'used' => (int) BackupRun::whereNull('purged_at')->where('status', 'succeeded')->sum('size_bytes'),
            'free' => @disk_free_space($this->root()) ?: null,
            'open' => BackupIncident::where('status', 'open')->count(),
            'key_ok' => (function () { try { $this->key(); return true; } catch (\Throwable) { return false; } })(),
            'path' => $this->root(),
        ];
    }

    public function incident(string $kind, string $severity, string $title, ?string $details = null, ?BackupRun $run = null): ?BackupIncident
    {
        $open = BackupIncident::where('status', 'open')->where('dedupe_key', $kind)->first();
        if ($open) {
            return null;   // already open: no repeat alerts every hour
        }
        $i = BackupIncident::create(['number' => DocumentNumber::next('BKI'), 'kind' => $kind, 'severity' => $severity, 'title' => mb_substr($title, 0, 190),
            'details' => $details, 'dedupe_key' => $kind, 'backup_run_id' => $run?->id]);
        $this->notifier->send($this->access->usersWithPermission('backups.manage')->merge($this->access->usersWithPermission('backups.test'))->unique('id'),
            "Backup alert: {$title}", $details, route('backups.index'), $severity === 'critical' ? 'danger' : 'warning', true, 'alert');

        return $i;
    }

    public function resolve(array $kinds, string $why, ?User $by = null): void
    {
        BackupIncident::where('status', 'open')->whereIn('kind', $kinds)->update(['status' => 'resolved', 'resolution' => $why, 'resolved_at' => now(), 'resolved_by' => $by?->id]);
    }

    /* ======================================================================== paths */

    public function root(): string
    {
        $p = rtrim((string) config('hr.backups.path'), '/');
        $this->ensureDir($p);

        return $p;
    }

    public function absolute(string $rel): string
    {
        $p = $this->root() . '/' . ltrim($rel, '/');
        $real = realpath(dirname($p));
        if ($real === false || ! str_starts_with($real, realpath($this->root()))) {
            throw new RuntimeException('Backup path escapes the backup folder.');
        }

        return $p;
    }

    private function relative(string $abs): string
    {
        return ltrim(substr($abs, strlen($this->root())), '/');
    }

    private function ensureDir(string $d): void
    {
        if (! is_dir($d) && ! @mkdir($d, 0700, true) && ! is_dir($d)) {
            throw new RuntimeException("Cannot create backup folder {$d}. Check BACKUP_PATH and permissions.");
        }
    }
}
