<?php

namespace App\Http\Middleware\Api;

use App\Integrations\Support\IntegrationHttp;
use App\Integrations\Support\Redactor;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** First API middleware: request id, JSON-only, and one inbound log row per call (integration "api"). */
class ApiRequestContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $requestId = (string) Str::ulid();
        $request->attributes->set('api_request_id', $requestId);
        $request->headers->set('Accept', 'application/json');
        $started = microtime(true);

        $response = $next($request);
        $response->headers->set('X-Request-Id', $requestId);

        try {
            app(IntegrationHttp::class)->log('api', $request->route()?->getName() ?? $request->path(), [
                'direction'      => 'inbound',
                'status'         => $response->getStatusCode() < 400 ? 'success' : 'failed',
                'http_status'    => $response->getStatusCode(),
                'method'         => $request->method(),
                'url'            => $request->url(),
                'request'        => Redactor::encode($request->except(['password'])),
                'response'       => $response->getStatusCode() >= 400 ? Redactor::text((string) $response->getContent()) : null,
                'duration_ms'    => (int) round((microtime(true) - $started) * 1000),
                'correlation_id' => $requestId,
            ]);
        } catch (Throwable $e) {
            report($e); // logging must never break the API response
        }

        return $response;
    }
}
