<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Integrations\IntegrationManager;
use App\Support\ApiError;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MapsApiController extends Controller
{
    public function geocode(Request $request, IntegrationManager $integrations): JsonResponse
    {
        $data   = $request->validate(['address' => ['required', 'string', 'max:200']]);
        $result = $integrations->maps()->geocode($data['address']);

        return $result->ok
            ? response()->json(['data' => $result->data])
            : ApiError::response('not_found', $result->message, 404);
    }
}
