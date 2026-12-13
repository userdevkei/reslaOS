<?php

namespace App\Integrations\Drivers\Sms;

use App\Integrations\Contracts\SmsGateway;
use App\Integrations\Drivers\Driver;
use App\Integrations\Support\Phone;
use App\Integrations\Support\Result;
use Illuminate\Support\Str;

class MockSms extends Driver implements SmsGateway
{
    public function send(string $to, string $message): Result
    {
        $id = 'MOCK-SMS-' . Str::upper(Str::random(10));
        $this->logMock('sms.send', ['to' => $to, 'message' => $message], ['messageId' => $id, 'status' => 'Success']);

        return Result::ok('Simulated (mock driver): nothing was sent.', $id);
    }

    public function test(array $input = []): Result
    {
        $to = Phone::normalize($input['phone'] ?? null) ?? '254700000000';

        return $this->send($to, 'Mock test message');
    }
}
