<?php

namespace App\Support;

use App\Integrations\Exceptions\IntegrationDisabledException;
use App\Integrations\Exceptions\IntegrationException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * One error model for the whole API:
 *   { "error": { "code": "validation_failed", "message": "...", "details": {...}, "request_id": "..." } }
 */
final class ApiError
{
    public static function response(string $code, string $message, int $status, array $details = [], array $headers = []): JsonResponse
    {
        return response()->json(['error' => array_filter([
            'code'       => $code,
            'message'    => $message,
            'details'    => $details ?: null,
            'request_id' => request()->attributes->get('api_request_id'),
        ], fn ($v) => $v !== null)], $status, $headers);
    }

    public static function fromException(Throwable $e): JsonResponse
    {
        return match (true) {
            $e instanceof ValidationException          => self::response('validation_failed', 'The given data was invalid.', 422, $e->errors()),
            $e instanceof AuthenticationException      => self::response('unauthenticated', $e->getMessage() ?: 'Unauthenticated.', 401),
            $e instanceof AuthorizationException,
            $e instanceof AccessDeniedHttpException    => self::response('forbidden', $e->getMessage() ?: 'Forbidden.', 403),
            $e instanceof ModelNotFoundException,
            $e instanceof NotFoundHttpException        => self::response('not_found', 'Resource not found.', 404),
            $e instanceof MethodNotAllowedHttpException => self::response('method_not_allowed', 'Method not allowed.', 405),
            $e instanceof ThrottleRequestsException    => self::response('rate_limited', 'Too many requests. Slow down and retry later.', 429, [], $e->getHeaders()),
            $e instanceof IntegrationDisabledException => self::response('integration_disabled', $e->getMessage(), 503),
            $e instanceof IntegrationException         => self::response('provider_error', $e->getMessage(), 502),
            $e instanceof HttpExceptionInterface       => self::response('http_error', $e->getMessage() ?: 'HTTP error.', $e->getStatusCode(), [], $e->getHeaders()),
            default                                    => self::response('server_error', config('app.debug') ? $e->getMessage() : 'Unexpected server error.', 500),
        };
    }
}
