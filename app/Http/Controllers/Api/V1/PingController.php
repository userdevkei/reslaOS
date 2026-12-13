<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PingController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $client = $request->attributes->get('api_client');

        return response()->json([
            'status'    => 'ok',
            'time'      => now()->toIso8601String(),
            'client'    => $client->name,
            'scopes'    => $client->scopes,
            'rate_limit_per_minute' => $client->rate_limit_per_minute,
        ]);
    }
}
