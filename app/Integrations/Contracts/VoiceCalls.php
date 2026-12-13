<?php

namespace App\Integrations\Contracts;

/** Click-to-call: ring $agentPhone from the company voice number; the callback then dials the customer. */
interface VoiceCalls extends Testable
{
    /** @return array{ok: bool, session_id: ?string, error: ?string} */
    public function call(string $agentPhone, string $clientRequestId): array;

    /** XML answer for the provider's callback: connect to these numbers. */
    public function dialXml(array $phones, bool $record): string;

    public function virtualNumber(): string;
}
