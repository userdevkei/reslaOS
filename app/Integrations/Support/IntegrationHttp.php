<?php

namespace App\Integrations\Support;

use App\Integrations\Exceptions\IntegrationException;
use App\Models\Integration;
use App\Models\IntegrationLog;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * The only way drivers talk to providers: timeouts, retry on network failure, and a redacted log row per call.
 *
 * $options: json | form | query (payload), headers, token (Bearer), basic => [user, pass], timeout, retries
 */
class IntegrationHttp
{
    public function send(Integration $integration, string $operation, string $method, string $url, array $options = []): Response
    {
        $correlationId = (string) Str::ulid();
        $started       = microtime(true);

        $request = Http::timeout($options['timeout'] ?? 25)
            ->connectTimeout(10)
            ->acceptJson()
            ->withHeaders(['X-Correlation-Id' => $correlationId] + ($options['headers'] ?? []))
            ->retry($options['retries'] ?? 2, 500, fn ($e) => $e instanceof ConnectionException, throw: false);

        if (isset($options['token'])) {
            $request = $request->withToken($options['token']);
        }
        if (isset($options['basic'])) {
            $request = $request->withBasicAuth(...$options['basic']);
        }

        $payload = match (true) {
            isset($options['json'])  => ['json' => $options['json']],
            isset($options['form'])  => ['form_params' => $options['form']],
            isset($options['query']) => ['query' => $options['query']],
            default                  => [],
        };
        if (isset($options['form'])) {
            $request = $request->asForm();
        }

        $response = null;
        $error    = null;

        try {
            $response = $request->send($method, $url, $payload);
            if ($response->failed()) {
                $error = 'HTTP ' . $response->status() . ': ' . Str::limit(trim($response->body()), 400);
            }
        } catch (ConnectionException $e) {
            $error = 'Connection failed: ' . $e->getMessage();
        }

        $this->log($integration, $operation, [
            'method'         => strtoupper($method),
            'url'            => Str::before($url, '?'),
            'request'        => Redactor::encode($options['json'] ?? $options['form'] ?? $options['query'] ?? null),
            'response'       => $response ? Redactor::text($response->body()) : null,
            'http_status'    => $response?->status(),
            'status'         => $response && $response->successful() ? 'success' : 'failed',
            'error'          => $error,
            'duration_ms'    => (int) round((microtime(true) - $started) * 1000),
            'correlation_id' => $correlationId,
        ]);

        if (! $response) {
            throw new IntegrationException("{$integration->label()}: {$error}");
        }

        return $response;
    }

    /** For mocks, SDK-less calls and inbound traffic. */
    public function log(Integration|string $integration, string $operation, array $fields): void
    {
        $key = $integration instanceof Integration ? $integration->key : $integration;

        foreach (['url' => 500, 'error' => 1000, 'operation' => 80] as $field => $max) {
            if (isset($fields[$field]) && is_string($fields[$field])) {
                $fields[$field] = mb_substr($fields[$field], 0, $max);
            }
        }

        IntegrationLog::create(array_merge([
            'integration'   => $key,
            'operation'     => mb_substr($operation, 0, 80),
            'direction'     => 'outbound',
            'status'        => 'success',
            'environment'   => $integration instanceof Integration ? ($integration->isMock() ? 'mock' : $integration->environment) : null,
            'api_client_id' => app()->runningInConsole() ? null : request()->attributes->get('api_client')?->getKey(),
            'created_at'    => now(),
        ], $fields));
    }
}
