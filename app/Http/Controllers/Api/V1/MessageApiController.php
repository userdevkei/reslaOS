<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Messaging\MessageSender;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MessageApiController extends Controller
{
    public function sms(Request $request, MessageSender $sender): JsonResponse
    {
        $data = $request->validate([
            'to'      => ['required', 'string', 'max:20'],
            'message' => ['required', 'string', 'max:918'], // 6 SMS segments
        ]);

        $message = $sender->sms($data['to'], $data['message'], null, null, $request->attributes->get('api_client'));

        return response()->json(['data' => [
            'id'                  => $message->id,
            'channel'             => $message->channel,
            'to'                  => $message->recipient,
            'status'              => $message->status,
            'provider_message_id' => $message->provider_message_id,
            'error'               => $message->error,
        ]], $message->status === 'failed' ? 422 : 202);
    }
}
