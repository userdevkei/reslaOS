<?php

namespace App\Services\Finance;

use App\Models\BankAccount;
use App\Models\BankImport;
use App\Models\BankLine;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\User;
use App\Support\SheetReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * M014 statement reconciliation (bank and M-Pesa).
 * Statement lines are imported (de-duplicated by fingerprint), then matched to receipts: by reference first, then by a
 * unique amount within ±3 days. Money on the statement with no receipt becomes a receipt (customer chosen) or is ignored
 * with a reason (bank charges, transfers). Receipts with no statement line are "in transit" until they appear.
 */
class BankRecService
{
    private const ALIASES = [
        'date' => ['date', 'txn_date', 'transaction', 'completion', 'value', 'posting', 'trans'],
        'description' => ['description', 'details', 'narration', 'particulars', 'narrative'],
        'reference' => ['reference', 'receipt', 'ref', 'cheque', 'ref.'],
        'in' => ['money_in', 'paid', 'credit', 'credits', 'deposit', 'deposits', 'in'],
        'out' => ['money_out', 'withdrawn', 'debit', 'debits', 'withdrawal', 'withdrawals', 'out'],
        'amount' => ['amount'],
        'balance' => ['balance', 'running', 'closing'],
    ];

    public function __construct(private PaymentService $payments) {}

    public function import(BankAccount $acc, UploadedFile $file, User $by): BankImport
    {
        $sha = hash_file('sha256', $file->getRealPath());
        if (BankImport::where('bank_account_id', $acc->id)->where('sha256', $sha)->exists()) {
            throw ValidationException::withMessages(['file' => 'This exact file was already imported.']);
        }
        $rows = SheetReader::rows($file, [], 20000);
        if (! $rows) {
            throw ValidationException::withMessages(['file' => 'No rows found.']);
        }
        $headers = array_keys(reset($rows));
        $col = [];
        foreach (self::ALIASES as $k => $names) {
            $col[$k] = collect($headers)->first(fn ($h) => in_array($h, $names, true));
        }
        if (! $col['date'] || (! $col['amount'] && ! $col['in'] && ! $col['out'])) {
            throw ValidationException::withMessages(['file' => 'Need a date column and amount (or money in / money out) columns. Found: ' . implode(', ', $headers) . '. Use the template or remove title rows above the table.']);
        }

        return DB::transaction(function () use ($acc, $file, $by, $sha, $rows, $col) {
            $imp = BankImport::create(['bank_account_id' => $acc->id, 'filename' => mb_substr($file->getClientOriginalName(), 0, 190), 'sha256' => $sha, 'created_by' => $by->id]);
            $n = $dup = 0;
            $dates = [];
            $lastBalance = null;
            foreach ($rows as $r) {
                $date = SheetReader::date($r[$col['date']] ?? null);
                $amt = $col['amount'] ? $this->num($r[$col['amount']] ?? null) : $this->num($r[$col['in']] ?? null) - abs($this->num($r[$col['out']] ?? null));
                if (! $date || abs($amt) < 0.005) {
                    continue;
                }
                $desc = $col['description'] ? mb_substr((string) ($r[$col['description']] ?? ''), 0, 255) : null;
                $ref = $col['reference'] ? mb_substr(strtoupper(trim((string) ($r[$col['reference']] ?? ''))), 0, 80) : null;
                $bal = $col['balance'] && ($r[$col['balance']] ?? null) !== null ? $this->num($r[$col['balance']]) : null;
                $fp = hash('sha256', implode('|', [$date, number_format($amt, 2, '.', ''), $ref, $desc, $bal]));
                $ins = DB::table('bank_lines')->insertOrIgnore(['id' => BankLine::generateStringId(), 'bank_account_id' => $acc->id, 'bank_import_id' => $imp->id,
                    'txn_date' => $date, 'description' => $desc, 'reference' => $ref ?: null, 'amount' => round($amt, 2), 'balance' => $bal, 'fingerprint' => $fp,
                    'status' => 'unmatched', 'created_at' => now(), 'updated_at' => now()]);
                $ins ? $n++ : $dup++;
                $dates[] = $date;
                $lastBalance = $bal ?? $lastBalance;
            }
            sort($dates);
            $imp->forceFill(['lines' => $n, 'duplicates' => $dup, 'period_from' => $dates[0] ?? null, 'period_to' => end($dates) ?: null, 'closing_balance' => $lastBalance])->save();
            audit('bank.imported', "Statement {$imp->filename} imported to {$acc->name}: {$n} lines, {$dup} duplicates", $acc);

            return $imp;
        });
    }

    /** @return int lines matched */
    public function autoMatch(BankAccount $acc): int
    {
        $n = 0;
        $pool = Payment::where('status', 'posted')->whereNull('bank_line_id')->whereIn('method', $acc->methods ?? [])->get();
        foreach (BankLine::where('bank_account_id', $acc->id)->where('status', 'unmatched')->where('amount', '>', 0)->orderBy('txn_date')->get() as $line) {
            $hay = strtoupper(($line->reference ?? '') . ' ' . ($line->description ?? ''));
            $hit = $pool->first(fn ($p) => $p->reference && abs((float) $p->amount - (float) $line->amount) < 0.01 && str_contains($hay, strtoupper($p->reference)));
            if (! $hit) {
                $near = $pool->filter(fn ($p) => abs((float) $p->amount - (float) $line->amount) < 0.01 && abs($p->received_on->diffInDays($line->txn_date, false)) <= 3);
                $hit = $near->count() === 1 ? $near->first() : null;
            }
            if ($hit) {
                $this->link($line, collect([$hit]), null, 'auto');
                $pool = $pool->reject(fn ($p) => $p->id === $hit->id);
                $n++;
            }
        }

        return $n;
    }

    public function match(BankLine $line, array $paymentIds, User $by): void
    {
        $ps = Payment::whereIn('id', $paymentIds)->where('status', 'posted')->whereNull('bank_line_id')->get();
        if ($ps->count() !== count(array_unique($paymentIds))) {
            throw ValidationException::withMessages(['payments' => 'A chosen receipt is reversed or already matched.']);
        }
        if (abs((float) $ps->sum('amount') - (float) $line->amount) > 0.01) {
            throw ValidationException::withMessages(['payments' => 'Receipts total KES ' . number_format((float) $ps->sum('amount'), 2) . '; the statement line is KES ' . number_format((float) $line->amount, 2) . '.']);
        }
        $this->link($line, $ps, $by, 'manual');
    }

    private function link(BankLine $line, $payments, ?User $by, string $how): void
    {
        DB::transaction(function () use ($line, $payments, $by, $how) {
            Payment::whereIn('id', $payments->pluck('id'))->update(['bank_line_id' => $line->id]);
            $line->forceFill(['status' => 'matched', 'match_method' => $how, 'matched_by' => $by?->id, 'matched_at' => now(), 'ignore_reason' => null])->save();
        });
    }

    public function unmatch(BankLine $line, User $by): void
    {
        DB::transaction(function () use ($line, $by) {
            Payment::where('bank_line_id', $line->id)->update(['bank_line_id' => null]);
            $line->forceFill(['status' => 'unmatched', 'match_method' => null, 'matched_by' => null, 'matched_at' => null, 'ignore_reason' => null])->save();
            audit('bank.unmatched', "Statement line {$line->txn_date->toDateString()} KES {$line->amount} unmatched", $line->account);
        });
    }

    public function ignore(BankLine $line, string $reason, User $by): void
    {
        $line->forceFill(['status' => 'ignored', 'ignore_reason' => $reason, 'matched_by' => $by->id, 'matched_at' => now()])->save();
    }

    /** Money on the statement nobody receipted: receipt it to a customer and match in one step. */
    public function receiptFromLine(BankLine $line, Customer $customer, User $by): Payment
    {
        if ($line->status !== 'unmatched' || (float) $line->amount <= 0) {
            throw ValidationException::withMessages(['line' => 'Only unmatched money-in lines can be receipted.']);
        }

        return DB::transaction(function () use ($line, $customer, $by) {
            $kind = $line->account->kind;
            $p = $this->payments->receive($customer, ['method' => $kind === 'mpesa' ? 'mpesa' : ($kind === 'cash' ? 'cash' : 'bank'), 'amount' => (float) $line->amount,
                'reference' => $line->reference ?: 'BNK-' . $line->id, 'received_on' => $line->txn_date->toDateString(),
                'notes' => 'From statement: ' . mb_substr((string) $line->description, 0, 200)], null, $by);
            $this->link($line, collect([$p]), $by, 'created');

            return $p;
        });
    }

    public function summary(BankAccount $acc): array
    {
        $last = BankLine::where('bank_account_id', $acc->id)->whereNotNull('balance')->orderByDesc('txn_date')->orderByDesc('created_at')->first();
        $transit = Payment::where('status', 'posted')->whereNull('bank_line_id')->whereIn('method', $acc->methods ?? []);

        return [
            'statement_balance' => $last?->balance, 'statement_date' => $last?->txn_date,
            'unmatched_in' => (float) BankLine::where('bank_account_id', $acc->id)->where('status', 'unmatched')->where('amount', '>', 0)->sum('amount'),
            'unmatched_out' => (float) BankLine::where('bank_account_id', $acc->id)->where('status', 'unmatched')->where('amount', '<', 0)->sum('amount'),
            'unmatched_count' => BankLine::where('bank_account_id', $acc->id)->where('status', 'unmatched')->count(),
            'transit' => (float) (clone $transit)->sum('amount'), 'transit_count' => (clone $transit)->count(),
        ];
    }

    private function num(mixed $v): float
    {
        if ($v === null || $v === '') {
            return 0.0;
        }
        $s = str_replace([',', ' ', 'KES', 'KSh', 'Ksh'], '', (string) $v);
        $neg = str_starts_with($s, '(') && str_ends_with($s, ')');

        return (float) trim($s, '()') * ($neg ? -1 : 1);
    }
}
