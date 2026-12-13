<?php

namespace App\Http\Controllers\Payments;

use App\Http\Controllers\Controller;
use App\Integrations\Exceptions\IntegrationDisabledException;
use App\Integrations\Exceptions\IntegrationException;
use App\Integrations\IntegrationManager;
use App\Models\MpesaTransaction;
use App\Services\Payments\MpesaService;
use App\Support\DataTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MpesaController extends Controller
{
    public function __construct(private MpesaService $mpesa, private IntegrationManager $integrations) {}

    public function index(): View
    {
        return view('payments.mpesa.index', ['connector' => $this->integrations->get('daraja')]);
    }

    public function data(Request $request): JsonResponse
    {
        $query = MpesaTransaction::query()->with('initiator:id,first_name,last_name', 'apiClient:id,name')
            ->when($request->input('status'), fn (Builder $q, $v) => $q->where('status', $v))
            ->when($request->input('type'), fn (Builder $q, $v) => $q->where('type', $v));

        return DataTable::respond($request, $query, [
            'when'      => ['order' => 'created_at'],
            'type'      => ['order' => 'type'],
            'phone'     => ['search' => ['phone', 'payer_name'], 'order' => 'phone'],
            'amount'    => ['order' => 'amount'],
            'reference' => ['search' => ['account_reference', 'checkout_request_id'], 'order' => 'account_reference'],
            'receipt'   => ['search' => ['mpesa_receipt'], 'order' => 'mpesa_receipt'],
            'status'    => ['order' => 'status'],
        ], fn (MpesaTransaction $t) => [
            'when'      => e(local_datetime($t->created_at)),
            'type'      => '<span class="badge">' . e(strtoupper($t->type)) . '</span>' . ($t->environment !== 'live' ? ' <span class="badge badge-warning">' . e($t->environment) . '</span>' : ''),
            'phone'     => e($t->phone ?? '—') . ($t->payer_name ? '<div class="muted small">' . e($t->payer_name) . '</div>' : ''),
            'amount'    => e(format_money($t->paid_amount ?? $t->amount)),
            'reference' => e($t->account_reference ?? '—'),
            'receipt'   => '<span class="mono">' . e($t->mpesa_receipt ?? '—') . '</span>',
            'status'    => '<span class="badge badge-' . $t->statusTone() . '">' . e(ucfirst($t->status)) . '</span>',
            'by'        => e($t->initiator?->name ?? ($t->apiClient ? 'API: ' . $t->apiClient->name : ($t->type === 'c2b' ? 'Customer' : '—'))),
            'actions'   => '<a href="' . e(route('payments.mpesa.show', $t)) . '" class="btn btn-secondary btn-sm">View</a>',
        ], fn (Builder $q) => $q->orderByDesc('created_at'));
    }

    public function create(): View
    {
        return view('payments.mpesa.create', ['connector' => $this->integrations->get('daraja')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'phone'       => ['required', 'string', 'max:20'],
            'amount'      => ['required', 'numeric', 'min:1', 'max:250000'],
            'reference'   => ['required', 'string', 'max:12'],
            'description' => ['nullable', 'string', 'max:13'],
        ]);

        try {
            $tx = $this->mpesa->requestPayment($data['phone'], $data['amount'], $data['reference'], $data['description'] ?? null, $request->user());
        } catch (IntegrationDisabledException|IntegrationException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('payments.mpesa.show', $tx)->with(
            $tx->status === 'failed' ? 'error' : 'status',
            $tx->status === 'failed' ? 'M-Pesa rejected the request: ' . $tx->result_desc : 'Payment request sent. The customer should see the M-Pesa prompt on their phone.'
        );
    }

    public function show(MpesaTransaction $transaction): View
    {
        return view('payments.mpesa.show', ['tx' => $transaction->load('initiator', 'apiClient'), 'connector' => $this->integrations->get('daraja')]);
    }

    public function refresh(MpesaTransaction $transaction): RedirectResponse
    {
        try {
            $message = $this->mpesa->refreshStatus($transaction);
        } catch (IntegrationDisabledException|IntegrationException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', $message);
    }

    /** Mock driver only: run a Safaricom-shaped callback through the real handler. */
    public function simulate(Request $request, MpesaTransaction $transaction): RedirectResponse
    {
        abort_unless($transaction->driver === 'mock' && $transaction->status === 'pending', 422, 'Only pending mock transactions can be simulated.');

        $this->mpesa->handleStkCallback($this->mpesa->simulatedCallback($transaction, $request->boolean('success')));

        return back()->with('status', 'Simulated callback applied.');
    }
}
