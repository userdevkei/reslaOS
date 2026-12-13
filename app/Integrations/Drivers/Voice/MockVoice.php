<?php

namespace App\Integrations\Drivers\Voice;

use App\Integrations\Contracts\VoiceCalls;
use App\Integrations\Drivers\Driver;
use App\Integrations\Support\Result;

class MockVoice extends Driver implements VoiceCalls
{
    public function call(string $agentPhone, string $clientRequestId): array
    {
        $this->logMock('voice.call', ['to' => $agentPhone, 'clientRequestId' => $clientRequestId]);

        return ['ok' => true, 'session_id' => 'MOCK-' . $clientRequestId, 'error' => null];
    }

    public function dialXml(array $phones, bool $record): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><Response><Say>Mock call.</Say></Response>';
    }

    public function virtualNumber(): string { return '+254700000000'; }

    public function test(array $input = []): Result { return Result::ok('Mock: calls are logged, nobody is rung.'); }
}
