<?php

namespace App\Integrations\Contracts;

use App\Integrations\Support\Result;

interface WhatsAppChannel extends Testable
{
    /** Free text: only allowed within 24h of the customer's last message (Meta rule). */
    public function sendText(string $to, string $body): Result;

    /** Approved template: required to start a conversation. */
    public function sendTemplate(string $to, string $template, string $language = 'en', array $components = []): Result;

    public function verifySignature(string $rawBody, ?string $signatureHeader): bool;
}
