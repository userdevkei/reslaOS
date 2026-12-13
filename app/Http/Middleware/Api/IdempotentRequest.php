<?php

namespace App\Http\Middleware\Api;

use App\Models\ApiIdempotencyKey;
use App\Support\ApiError;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Idempotency-Key header (required on money/message endpoints).
 * Same key + same body  → the stored response is replayed (Idempotent-Replayed: true); nothing runs twice.
 * Same key + other body → 422. Still running → 409. 5xx responses are not stored, so the client can retry.
 */
class IdempotentRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = (string) $request->header('Idempotency-Key', '');

        if ($key === '' || strlen($key) > 100) {
            return ApiError::response('idempotency_key_required', 'Send a unique Idempotency-Key header (max 100 chars) with this request.', 400);
        }

        $client = $request->attributes->get('api_client');
        $hash   = hash('sha256', $request->method() . '|' . $request->path() . '|' . $request->getContent());

        $existing = ApiIdempotencyKey::where('api_client_id', $client->getKey())->where('key', $key)->first();
        if ($existing) {
            return $this->replay($existing, $hash);
        }

        try {
            $record = ApiIdempotencyKey::create(['api_client_id' => $client->getKey(), 'key' => $key, 'request_hash' => $hash]);
        } catch (UniqueConstraintViolationException) {
            return ApiError::response('request_in_progress', 'A request with this Idempotency-Key is already being processed.', 409);
        }

        $response = $next($request);

        if ($response->getStatusCode() >= 500) {
            $record->delete();
        } else {
            $record->update(['response_status' => $response->getStatusCode(), 'response_body' => $response->getContent()]);
        }

        return $response;
    }

    private function replay(ApiIdempotencyKey $existing, string $hash): Response
    {
        if (! hash_equals($existing->request_hash, $hash)) {
            return ApiError::response('idempotency_key_reused', 'This Idempotency-Key was already used with a different request body.', 422);
        }
        if ($existing->response_status === null) {
            return ApiError::response('request_in_progress', 'A request with this Idempotency-Key is already being processed.', 409);
        }

        return response($existing->response_body, $existing->response_status)
            ->header('Content-Type', 'application/json')
            ->header('Idempotent-Replayed', 'true');
    }
}
