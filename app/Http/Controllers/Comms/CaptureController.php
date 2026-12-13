<?php

namespace App\Http\Controllers\Comms;

use App\Http\Controllers\Controller;
use App\Models\CommChannel;
use App\Services\Comms\CaptureService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Device capture endpoint (no session/CSRF). Auth: the phone's device token as
 * "Authorization: Bearer rcap_…", header X-Capture-Token, or ?token= (for forwarder apps that cannot set headers).
 */
class CaptureController extends Controller
{
    public function store(Request $request, CaptureService $capture): JsonResponse
    {
        $phone = $this->phone($request);
        if (! $phone->captureAllowed()) {
            return response()->json(['error' => 'Capture is off for this phone (inactive, or a personal device without recorded consent).'], 403);
        }
        $payload = $request->isJson() ? ($request->json()->all() ?: []) : $request->all();
        unset($payload['token']);

        return response()->json($capture->ingest($phone, $payload));
    }

    public function ping(Request $request): JsonResponse
    {
        $phone = $this->phone($request);
        $phone->forceFill(['device_seen_at' => now(), 'device_info' => mb_substr((string) $request->userAgent(), 0, 190)])->save();

        return response()->json(['ok' => true, 'number' => $phone->address, 'capture' => ['sms' => $phone->capture_sms, 'calls' => $phone->capture_calls],
            'allowed' => $phone->captureAllowed(), 'only_sim' => $phone->address]);
    }

    private function phone(Request $request): CommChannel
    {
        $token = $request->bearerToken() ?: $request->header('X-Capture-Token') ?: $request->query('token');

        return CommChannel::forDeviceToken($token) ?? abort(401, 'Unknown device token');
    }
}
