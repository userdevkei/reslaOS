<?php

namespace App\Integrations\Drivers\WhatsApp;

use App\Integrations\Contracts\WhatsAppChannel;
use App\Integrations\Drivers\Driver;
use App\Integrations\Support\Result;
use Illuminate\Support\Str;

class MockWhatsApp extends Driver implements WhatsAppChannel
{
    public function sendText(string $to, string $body): Result
    {
        return $this->fake('whatsapp.send_text', ['to' => $to, 'body' => $body]);
    }

    public function sendTemplate(string $to, string $template, string $language = 'en', array $components = []): Result
    {
        return $this->fake('whatsapp.send_template', ['to' => $to, 'template' => $template, 'language' => $language]);
    }

    public function verifySignature(string $rawBody, ?string $signatureHeader): bool
    {
        return true; // mock accepts unsigned test webhooks
    }

    public function test(array $input = []): Result
    {
        $this->logMock('whatsapp.test');

        return Result::ok('Mock driver: no connection made.');
    }

    private function fake(string $operation, array $request): Result
    {
        $id = 'wamid.MOCK' . Str::upper(Str::random(16));
        $this->logMock($operation, $request, ['messages' => [['id' => $id]]]);

        return Result::ok('Simulated (mock driver): nothing was sent.', $id);
    }
}
