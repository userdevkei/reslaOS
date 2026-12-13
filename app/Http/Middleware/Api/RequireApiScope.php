<?php

namespace App\Http\Middleware\Api;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** ->middleware('api.scope:payments:write') */
class RequireApiScope
{
    public function handle(Request $request, Closure $next, string $scope): Response
    {
        $client = $request->attributes->get('api_client');

        if (! $client || ! $client->hasScope($scope)) {
            throw new AccessDeniedHttpException("This API key lacks the \"{$scope}\" scope.");
        }

        return $next($request);
    }
}
