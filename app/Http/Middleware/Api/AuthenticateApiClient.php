<?php

namespace App\Http\Middleware\Api;

use App\Models\ApiClient;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** Authorization: Bearer rsl_XXXXXXXX_<secret>   (or X-Api-Key header) */
class AuthenticateApiClient
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->bearerToken() ?: $request->header('X-Api-Key');

        if (! $key || ! preg_match('/^(rsl_[A-Za-z0-9]{8})_[A-Za-z0-9]{40}$/', $key, $m)) {
            throw new AuthenticationException('Missing or malformed API key. Send: Authorization: Bearer <key>.');
        }

        $client = ApiClient::where('key_prefix', $m[1])->first();

        // Constant-time comparison of the full-key hash; same message for every failure.
        if (! $client || ! hash_equals($client->key_hash, hash('sha256', $key)) || ! $client->isUsable()) {
            throw new AuthenticationException('Invalid, revoked or expired API key.');
        }

        if ($client->allowed_ips && ! IpUtils::checkIp($request->ip(), $client->allowed_ips)) {
            throw new AccessDeniedHttpException('This API key is not allowed from IP ' . $request->ip() . '.');
        }

        $request->attributes->set('api_client', $client);

        if (! $client->last_used_at || $client->last_used_at->lt(now()->subMinute())) {
            $client->forceFill(['last_used_at' => now(), 'last_used_ip' => $request->ip()])->saveQuietly();
        }

        return $next($request);
    }
}
