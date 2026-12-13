<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\MpesaTransaction;
use App\Services\Payments\MpesaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MpesaApiController extends Controller
{
    public function store(Request $request, MpesaService $mpesa): JsonResponse
    {
        $data = $request->validate([
            'phone'       => ['required', 'string', 'max:20'],
            'amount'      => ['required', 'numeric', 'min:1', 'max:250000'],
            'reference'   => ['required', 'string', 'max:12'],
            'description' => ['nullable', 'string', 'max:13'],
        ]);

        $tx = $mpesa->requestPayment($data['phone'], $data['amount'], $data['reference'], $data['description'] ?? null, null, $request->attributes->get('api_client'));

        return response()->json(['data' => $this->present($tx)], $tx->status === 'failed' ? 422 : 202);
    }

    public function show(string $id): JsonResponse
    {
        return response()->json(['data' => $this->present(MpesaTransaction::findOrFail($id))]);
    }

    private function present(MpesaTransaction $t): array
    {
        return [
            'id'                  => $t->id,
            'type'                => $t->type,
            'status'              => $t->status,
            'phone'               => $t->phone,
            'amount'              => (float) $t->amount,
            'paid_amount'         => $t->paid_amount !== null ? (float) $t->paid_amount : null,
            'reference'           => $t->account_reference,
            'mpesa_receipt'       => $t->mpesa_receipt,
            'result_code'         => $t->result_code,
            'result_desc'         => $t->result_desc,
            'checkout_request_id' => $t->checkout_request_id,
            'transaction_time'    => $t->transaction_time?->toIso8601String(),
            'environment'         => $t->environment,
            'created_at'          => $t->created_at?->toIso8601String(),
        ];
    }
}
