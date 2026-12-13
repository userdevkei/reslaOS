<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\BankAccount;
use App\Models\BankLine;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Payment;
use App\Services\Finance\BankRecService;
use App\Support\SimpleSheet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** M014 bank / M-Pesa / cash reconciliation: import statements, match to receipts, clear the rest. */
class BankRecController extends Controller
{
    public function __construct(private BankRecService $rec) {}

    public function index(): View
    {
        $accounts = BankAccount::orderByDesc('is_active')->orderBy('name')->get();

        return view('bank.index', ['accounts' => $accounts, 'summaries' => $accounts->mapWithKeys(fn ($a) => [$a->id => $this->rec->summary($a)]),
            'branches' => Branch::where('is_active', true)->orderBy('name')->pluck('name', 'id'), 'methods' => config('finance.payments.methods')]);
    }

    public function save(Request $request, ?BankAccount $account = null): RedirectResponse
    {
        $account = $account?->exists ? $account : null;   // the store route resolves an empty model
        $d = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('bank_accounts', 'name')->ignore($account?->id)], 'kind' => ['required', Rule::in(['bank', 'mpesa', 'cash'])],
            'bank_name' => ['nullable', 'string', 'max:80'], 'account_no' => ['nullable', 'string', 'max:40'], 'branch_id' => ['nullable', Rule::exists('branches', 'id')],
            'methods' => ['required', 'array', 'min:1'], 'methods.*' => [Rule::in(array_keys(config('finance.payments.methods')))], 'is_active' => ['nullable', 'boolean'],
        ], ['methods.required' => 'Choose which receipt methods land in this account.']);
        $d['is_active'] = $request->boolean('is_active', ! $account);
        if ($account) {
            $account->update($d);
        } else {
            $account = BankAccount::create($d);
        }

        return redirect()->route('bank.show', $account)->with('status', "Account {$account->name} saved.");
    }

    public function show(Request $request, BankAccount $account): View
    {
        $show = $request->query('show', 'unmatched');
        $lines = BankLine::where('bank_account_id', $account->id)->with('payments.customer:id,name', 'matcher')
            ->when($show !== 'all', fn ($q) => $q->where('status', $show))->orderByDesc('txn_date')->limit(1000)->get();
        $transit = Payment::where('status', 'posted')->whereNull('bank_line_id')->whereIn('method', $account->methods ?? [])->with('customer:id,name')->orderBy('received_on')->limit(500)->get();

        return view('bank.show', ['account' => $account, 'summary' => $this->rec->summary($account), 'lines' => $lines, 'transit' => $transit, 'show' => $show,
            'imports' => $account->imports()->with('creator')->limit(20)->get()]);
    }

    public function import(Request $request, BankAccount $account): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:10240', 'mimes:xlsx,xls,csv,txt']]);
        $imp = $this->rec->import($account, $request->file('file'), $request->user());
        $auto = $this->rec->autoMatch($account);

        return back()->with('status', "{$imp->lines} lines imported" . ($imp->duplicates ? ", {$imp->duplicates} already on file" : '') . "; {$auto} matched to receipts automatically.");
    }

    public function template()
    {
        return SimpleSheet::download('bank-statement-template.xlsx', 'Statement', ['Date', 'Description', 'Reference', 'Credit', 'Debit', 'Balance'],
            [[today()->format('d/m/Y'), 'Deposit — Customer ABC', 'FT26112ABC', 25000, '', 125000], [today()->format('d/m/Y'), 'Bank charges', '', '', 150, 124850]],
            ['Dates as d/m/Y or Excel dates. Either Amount (signed) or Credit / Debit (M-Pesa: Paid in / Withdrawn). Remove title rows above the header.']);
    }

    public function autoMatch(BankAccount $account): RedirectResponse
    {
        return back()->with('status', $this->rec->autoMatch($account) . ' lines matched automatically.');
    }

    public function match(Request $request, BankLine $line): RedirectResponse
    {
        $d = $request->validate(['payments' => ['required', 'array', 'min:1'], 'payments.*' => ['string']]);
        abort_unless($line->status === 'unmatched', 422, 'This line is no longer unmatched.');
        $this->rec->match($line, $d['payments'], $request->user());

        return back()->with('status', 'Matched.');
    }

    public function unmatch(Request $request, BankLine $line): RedirectResponse
    {
        $this->rec->unmatch($line, $request->user());

        return back()->with('status', 'Line returned to unmatched.');
    }

    public function ignore(Request $request, BankLine $line): RedirectResponse
    {
        $d = $request->validate(['reason' => ['required', 'string', 'max:200']]);
        abort_unless($line->status === 'unmatched', 422);
        $this->rec->ignore($line, $d['reason'], $request->user());

        return back()->with('status', 'Line cleared: ' . $d['reason']);
    }

    public function receipt(Request $request, BankLine $line): RedirectResponse
    {
        $d = $request->validate(['customer_id' => ['required', Rule::exists('customers', 'id')]]);
        $p = $this->rec->receiptFromLine($line, Customer::findOrFail($d['customer_id']), $request->user());

        return back()->with('status', "Receipt {$p->number} created and matched" . ((float) $p->unallocated > 0 ? '; KES ' . number_format((float) $p->unallocated, 2) . ' left on account.' : '.'));
    }
}
