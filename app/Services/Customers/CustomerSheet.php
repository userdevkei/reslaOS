<?php

namespace App\Services\Customers;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Party;
use App\Models\Role;
use App\Models\User;
use App\Models\UserBranch;
use App\Services\Access\AccessService;
use App\Services\Parties\PartyMatcher;
use App\Support\SheetReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * Customers ⇄ Excel/CSV, optionally with a customer-portal login per row.
 *
 * Matching: code → that customer; else same KRA PIN or email as an existing customer → that customer; else a new customer.
 * A new row that strongly matches a party that is not yet a customer (e.g. a supplier) is linked to that party
 * instead of duplicating it; a strong match to an existing customer is an error asking for its code.
 * Blank cells leave existing values unchanged. Credit terms are not importable (credit requests need approval).
 * The whole file is rejected if any row is wrong; "check only" validates without saving.
 */
class CustomerSheet
{
    public const HEADERS = ['code', 'kind', 'name', 'first_name', 'last_name', 'kra_pin', 'phone', 'email', 'type', 'branch', 'source',
        'city', 'address', 'consent_sms', 'consent_email', 'consent_whatsapp', 'notes',
        'portal_login', 'login_first_name', 'login_last_name', 'login_email'];

    private const MAX_ROWS = 2000;
    private const PORTAL_ROLE = 'Customer';

    public function __construct(private CustomerService $customers, private PartyMatcher $matcher, private AccessService $access) {}

    public function template(bool $withCustomers): Spreadsheet
    {
        [$book, $sheet] = SheetReader::book('Customers', self::HEADERS, [0, 5, 6]);
        $r = 2;
        if ($withCustomers) {
            $logins = User::whereNotNull('customer_id')->get(['customer_id', 'first_name', 'last_name', 'email'])->keyBy('customer_id');
            Customer::with(['party', 'branch:id,code'])->where('source', '!=', 'walk_in_cash')->orWhereNull('source')->orderBy('name')
                ->chunk(500, function ($chunk) use ($sheet, &$r, $logins) {
                    foreach ($chunk as $c) {
                        $p = $c->party;
                        $u = $logins[$c->id] ?? null;
                        $sheet->fromArray([[$c->code, $p?->kind, $p?->kind === 'person' ? null : $c->name, $p?->first_name, $p?->last_name, $c->kra_pin, $c->phone, $c->email,
                            $c->type, $c->branch?->code, $c->source, $p?->city, $p?->address,
                            $c->consent_sms ? 'yes' : 'no', $c->consent_email ? 'yes' : 'no', $c->consent_whatsapp ? 'yes' : 'no', $c->notes,
                            $u ? 'yes' : 'no', $u?->first_name, $u?->last_name, $u?->email]], null, 'A' . $r++, true);
                    }
                });
        }
        SheetReader::finish($sheet, count(self::HEADERS), range(1, count(self::HEADERS) - 1));
        $last = max($r + 1000, 1100);
        SheetReader::dropdown($book, $sheet, 'B', $last, array_keys(Party::KINDS), 'kinds');
        SheetReader::dropdown($book, $sheet, 'I', $last, array_keys(config('sales.customer_types')), 'ctypes');
        SheetReader::dropdown($book, $sheet, 'K', $last, array_values(array_diff(array_keys(config('sales.customer_sources')), ['walk_in_cash'])), 'csources');
        foreach (['N', 'O', 'P', 'R'] as $col) {
            SheetReader::dropdown($book, $sheet, $col, $last, ['yes', 'no'], 'yn' . $col);
        }
        SheetReader::reference($book, [
            'How to fill' => [
                ['code', 'Existing customer code (e.g. CUS-…) to update it. Blank = new customer, unless the KRA PIN or email already belongs to a customer (then that one is updated).'],
                ['kind', 'organization or person. Blank = person if first_name is filled, otherwise organization.'],
                ['name', 'Organisations: the trading name (required). Persons: leave blank, use first_name / last_name.'],
                ['kra_pin, phone, email', 'Optional. PIN = letter, 9 digits, letter. Phone like +254712345678.'],
                ['type', 'One of the types below. Blank = retail for new customers.'],
                ['branch', 'Home branch code (or name).'],
                ['consent_*', 'yes / no. Marketing consent per channel. Only put yes where you hold the customer\'s consent; the import is recorded as the evidence source.'],
                ['portal_login', 'yes = create a customer-portal login (role "' . self::PORTAL_ROLE . '"). no / blank = no change. Existing logins are never removed by import.'],
                ['login_first_name, login_last_name', 'Who signs in. Persons default to the customer\'s own name; organisations must fill these.'],
                ['login_email', 'Sign-in email. Blank = the customer email. Must not belong to another user.'],
                ['Credit terms', 'Not importable: use a credit request on the customer so it goes through approval.'],
                ['Blank cells', 'Leave the existing value unchanged.'],
            ],
            'Types' => collect(config('sales.customer_types'))->map(fn ($l, $k) => [$k, $l])->values()->all(),
            'Sources' => collect(config('sales.customer_sources'))->except('walk_in_cash')->map(fn ($l, $k) => [$k, $l])->values()->all(),
            'Branches (code — name)' => Branch::where('is_active', true)->orderBy('code')->get(['code', 'name'])->map(fn ($b) => [$b->code, $b->name])->all(),
        ]);

        return $book;
    }

    /** @return array{created: int, linked: int, updated: int, unchanged: int, logins: int, invited: int, invite_errors: array, check_only: bool} */
    public function import(UploadedFile $file, bool $checkOnly, bool $sendInvites, User $actor): array
    {
        $rows = SheetReader::rows($file, ['code', 'name', 'email'], self::MAX_ROWS);
        $source = 'Import: ' . mb_substr($file->getClientOriginalName(), 0, 45);
        $types = array_keys(config('sales.customer_types'));
        $sources = array_diff(array_keys(config('sales.customer_sources')), ['walk_in_cash']);
        $branches = Branch::where('is_active', true)->get(['id', 'code', 'name']);
        $branchKey = $branches->mapWithKeys(fn ($b) => [mb_strtolower($b->code) => $b->id])->union($branches->mapWithKeys(fn ($b) => [mb_strtolower($b->name) => $b->id]));
        $portalRole = Role::where('name', self::PORTAL_ROLE)->first();
        $canLogins = $actor->can('users.create') && $portalRole && in_array($portalRole->id, $this->access->assignableRoleIds($actor), true);

        $codes = collect($rows)->pluck('code')->filter()->map(fn ($c) => strtoupper($c));
        $byCode = Customer::whereIn('code', $codes)->get()->keyBy('code');
        $pins = collect($rows)->pluck('kra_pin')->filter()->map(fn ($p) => PartyMatcher::pin($p));
        $emails = collect($rows)->pluck('email')->filter()->map(fn ($e) => Str::lower(trim($e)));
        $byPin = Customer::whereIn('kra_pin', $pins)->get()->keyBy(fn ($c) => strtoupper((string) $c->kra_pin));
        $byEmail = Customer::whereIn('email', $emails)->get()->keyBy(fn ($c) => Str::lower((string) $c->email));
        $loginEmails = collect($rows)->map(fn ($r) => Str::lower(trim((string) ($r['login_email'] ?? $r['email'] ?? ''))))->filter();
        $users = User::withTrashed()->whereIn('email', $loginEmails)->get()->keyBy(fn ($u) => Str::lower($u->email));

        $errors = [];
        $plan = [];
        $seen = ['pin' => [], 'email' => [], 'customer' => [], 'login' => []];

        foreach ($rows as $r => $row) {
            $err = [];
            $yn = fn (string $k) => $this->yesNo($row[$k] ?? null, $k, $err);
            $kind = mb_strtolower((string) ($row['kind'] ?? '')) ?: (filled($row['first_name'] ?? null) ? 'person' : 'organization');
            $email = filled($row['email'] ?? null) ? Str::lower(trim($row['email'])) : null;
            $pin = filled($row['kra_pin'] ?? null) ? PartyMatcher::pin($row['kra_pin']) : null;

            $v = Validator::make(['kind' => $kind, 'name' => $row['name'] ?? null, 'first_name' => $row['first_name'] ?? null, 'last_name' => $row['last_name'] ?? null,
                'kra_pin' => $row['kra_pin'] ?? null, 'phone' => $row['phone'] ?? null, 'email' => $email, 'type' => $row['type'] ?? null, 'source' => $row['source'] ?? null,
                'city' => $row['city'] ?? null, 'address' => $row['address'] ?? null, 'notes' => $row['notes'] ?? null], [
                'kind' => ['required', Rule::in(array_keys(Party::KINDS))],
                'name' => ['nullable', 'string', 'max:190'], 'first_name' => ['nullable', 'string', 'max:60'], 'last_name' => ['nullable', 'string', 'max:60'],
                'kra_pin' => ['nullable', 'regex:/^[A-Za-z][0-9]{9}[A-Za-z]$/'], 'phone' => ['nullable', 'regex:/^\+?[0-9 ]{7,20}$/'], 'email' => ['nullable', 'email', 'max:150'],
                'type' => ['nullable', Rule::in($types)], 'source' => ['nullable', Rule::in($sources)],
                'city' => ['nullable', 'string', 'max:80'], 'address' => ['nullable', 'string', 'max:255'], 'notes' => ['nullable', 'string', 'max:1000'],
            ], ['kra_pin.regex' => 'KRA PIN must be a letter, 9 digits and a letter', 'type.in' => 'type must be one of: ' . implode(', ', $types),
                'source.in' => 'source must be one of: ' . implode(', ', $sources)]);
            $err = array_merge($err, $v->errors()->all());

            // Which customer is this row?
            $customer = null;
            $matchedBy = null;
            if (filled($row['code'] ?? null)) {
                $customer = $byCode[strtoupper($row['code'])] ?? null;
                if ($customer) {
                    $matchedBy = 'code';
                } else {
                    $err[] = "customer code {$row['code']} not found (leave code blank to create a new customer)";
                }
            } elseif ($pin && isset($byPin[$pin])) {
                [$customer, $matchedBy] = [$byPin[$pin], 'KRA PIN'];
            } elseif ($email && isset($byEmail[$email])) {
                [$customer, $matchedBy] = [$byEmail[$email], 'email'];
            }
            if ($customer && blank($row['kind'] ?? null) && $customer->party) {
                $kind = $customer->party->kind;   // blank kind never flips an existing organisation into a person
            }
            if ($customer?->source === 'walk_in_cash') {
                $err[] = 'the shared walk-in cash account cannot be changed by import';
            }

            // Names
            if (! $customer) {
                if ($kind === 'person' && blank($row['first_name'] ?? null)) {
                    $err[] = 'first_name is required for a person';
                }
                if ($kind === 'organization' && blank($row['name'] ?? null)) {
                    $err[] = 'name is required for an organisation';
                }
            }

            // Duplicates inside the file
            foreach (['pin' => $pin, 'email' => $email] as $k => $val) {
                if ($val && isset($seen[$k][$val])) {
                    $err[] = ($k === 'pin' ? 'KRA PIN' : 'email') . " repeats row {$seen[$k][$val]}";
                }
                if ($val) {
                    $seen[$k][$val] = $r;
                }
            }
            if ($customer) {
                if (isset($seen['customer'][$customer->id])) {
                    $err[] = "same customer as row {$seen['customer'][$customer->id]}";
                }
                $seen['customer'][$customer->id] = $r;
            }

            // Existing person: a changed first or last name must keep the other half (display name is rebuilt from both).
            if ($customer && $customer->party?->kind === 'person' && (filled($row['first_name'] ?? null) || filled($row['last_name'] ?? null))) {
                $row['first_name'] ??= $customer->party->first_name;
                $row['last_name'] ??= $customer->party->last_name;
            }
            $partyData = array_filter([
                'kind' => $kind,
                'display_name' => $kind === 'organization' ? ($row['name'] ?? null) : null,
                'first_name' => $row['first_name'] ?? null, 'last_name' => $row['last_name'] ?? null,
                'kra_pin' => $pin, 'phone' => $row['phone'] ?? null, 'email' => $email,
                'city' => $row['city'] ?? null, 'address' => $row['address'] ?? null,
            ], fn ($v) => filled($v));

            // A new customer that looks like an existing party: reuse that party (supplier, lead…) or refuse a duplicate customer.
            $partyId = null;
            if (! $customer && ! $err) {
                $dupes = $this->matcher->blocking($this->matcher->candidates($partyData + ['display_name' => $partyData['display_name'] ?? trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''))]));
                $asCustomer = $dupes->first(fn ($d) => Customer::where('party_id', $d['party']->id)->exists());
                if ($asCustomer) {
                    $code = Customer::where('party_id', $asCustomer['party']->id)->value('code');
                    $err[] = "looks like existing customer {$code} ({$asCustomer['party']->display_name}: " . implode(', ', $asCustomer['reasons']) . ") — put {$code} in the code column to update it";
                } elseif ($dupes->count() === 1) {
                    $partyId = $dupes->first()['party']->id;
                } elseif ($dupes->count() > 1) {
                    $err[] = 'matches several existing parties (' . $dupes->map(fn ($d) => $d['party']->display_name)->implode('; ') . ') — create this customer on screen';
                }
            }

            $branchId = null;
            if (filled($row['branch'] ?? null)) {
                $branchId = $branchKey[mb_strtolower($row['branch'])] ?? null;
                if (! $branchId) {
                    $err[] = "branch \"{$row['branch']}\" not found (use the code)";
                }
            }

            $consents = [];
            foreach (['sms', 'email', 'whatsapp'] as $ch) {
                $val = $yn('consent_' . $ch);
                if ($val !== null) {
                    $consents['consent_' . $ch] = $val;
                }
            }

            // Portal login
            $login = null;
            if ($yn('portal_login') === true) {
                $loginEmail = Str::lower(trim((string) ($row['login_email'] ?? $email ?? '')));
                $first = $row['login_first_name'] ?? ($kind === 'person' ? ($row['first_name'] ?? null) : null);
                $last = $row['login_last_name'] ?? ($kind === 'person' ? ($row['last_name'] ?? null) : null);
                $existingUser = $users[$loginEmail] ?? null;
                if (! $canLogins) {
                    $err[] = 'portal_login needs the "Create users" permission and the right to assign the "' . self::PORTAL_ROLE . '" role';
                } elseif ($loginEmail === '' || ! filter_var($loginEmail, FILTER_VALIDATE_EMAIL)) {
                    $err[] = 'portal login needs a valid login_email (or customer email)';
                } elseif (isset($seen['login'][$loginEmail])) {
                    $err[] = "login email repeats row {$seen['login'][$loginEmail]}";
                } elseif ($existingUser && ($existingUser->trashed() || ! $customer || $existingUser->customer_id !== $customer->id)) {
                    $err[] = "login email {$loginEmail} already belongs to " . ($existingUser->customer_id ? 'another customer\'s login' : 'a staff user') . ' — use a different login_email';
                } elseif (! $existingUser && (blank($first) || blank($last))) {
                    $err[] = 'portal login needs login_first_name and login_last_name' . ($kind === 'organization' ? ' (the person who signs in)' : '');
                }
                $seen['login'][$loginEmail] = $r;
                $login = $existingUser ? null : ['email' => $loginEmail, 'first_name' => mb_substr(trim((string) $first), 0, 60), 'last_name' => mb_substr(trim((string) $last), 0, 60)];
            }

            if ($err) {
                $errors[] = "Row {$r}: " . implode('; ', array_unique($err)) . '.';
                continue;
            }

            $data = array_filter(['type' => $row['type'] ?? null, 'branch_id' => $branchId, 'source' => $row['source'] ?? null, 'notes' => $row['notes'] ?? null], fn ($v) => filled($v)) + $consents;
            $plan[] = compact('r', 'customer', 'matchedBy', 'partyId', 'partyData', 'data', 'login');
        }

        if ($errors) {
            throw ValidationException::withMessages(['file' => array_slice($errors, 0, 50)]);
        }
        if (! $plan) {
            throw ValidationException::withMessages(['file' => 'The file has no customer rows.']);
        }

        $counts = ['created' => 0, 'linked' => 0, 'updated' => 0, 'unchanged' => 0, 'logins' => 0, 'invited' => 0, 'invite_errors' => [], 'check_only' => $checkOnly];
        if ($checkOnly) {
            foreach ($plan as $p) {
                $p['customer'] ? $counts['updated']++ : ($p['partyId'] ? $counts['linked']++ : $counts['created']++);
                $counts['logins'] += $p['login'] ? 1 : 0;
            }

            return $counts;
        }

        $toInvite = [];
        DB::transaction(function () use ($plan, $actor, $source, $portalRole, &$counts, &$toInvite) {
            foreach ($plan as $p) {
                $data = $p['data'] + ['consent_source' => $source];
                if ($c = $p['customer']) {
                    $before = $c->only(['name', 'phone', 'email', 'kra_pin', 'type', 'branch_id', 'source', 'notes', 'consent_sms', 'consent_email', 'consent_whatsapp']);
                    $partyBefore = $c->party?->only(['city', 'address']);
                    $this->customers->update($c, $p['partyData'], $data, $actor);
                    $c->refresh();
                    $changed = $before !== $c->only(array_keys($before)) || $partyBefore !== $c->party?->only(['city', 'address']);
                    $changed ? $counts['updated']++ : $counts['unchanged']++;
                } else {
                    $c = $this->customers->create($p['partyData'], $data + ['type' => $data['type'] ?? 'retail', 'source' => $data['source'] ?? 'migration'], $actor, $p['partyId'], true);
                    $p['partyId'] ? $counts['linked']++ : $counts['created']++;
                }

                if ($p['login']) {
                    $u = new User($p['login'] + ['phone' => $c->phone]);
                    $u->password = Str::random(40);
                    $u->is_active = true;
                    $u->forceFill(['customer_id' => $c->id])->save();
                    $this->access->syncUserRoles($u, [$portalRole->id], $actor);
                    if ($c->branch_id) {
                        UserBranch::sync($u, [$c->branch_id], $actor);
                    }
                    audit('user.created', "Customer portal login {$u->email} created for {$c->code} by import", $u, meta: ['customer_id' => $c->id]);
                    $counts['logins']++;
                    $toInvite[] = $u;
                }
            }
            audit('customer.imported', "Customers imported: {$counts['created']} new, {$counts['linked']} linked to existing parties, {$counts['updated']} changed, {$counts['unchanged']} unchanged, {$counts['logins']} portal logins", null);
        });

        if ($sendInvites) {
            foreach ($toInvite as $u) {
                try {
                    if (Password::sendResetLink(['email' => $u->email]) === Password::RESET_LINK_SENT) {
                        $counts['invited']++;
                    } else {
                        $counts['invite_errors'][] = $u->email;
                    }
                } catch (\Throwable $e) {
                    report($e);
                    $counts['invite_errors'][] = $u->email;
                }
            }
        }

        return $counts;
    }

    private function yesNo(?string $value, string $column, array &$err): ?bool
    {
        $v = mb_strtolower(trim((string) $value));
        if ($v === '') {
            return null;
        }
        if (in_array($v, ['yes', 'y', '1', 'true'], true)) {
            return true;
        }
        if (in_array($v, ['no', 'n', '0', 'false'], true)) {
            return false;
        }
        $err[] = "{$column} must be yes or no";

        return null;
    }
}
