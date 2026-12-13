<?php

namespace App\Integrations\Drivers\Mailbox;

use App\Integrations\Contracts\Mailbox;
use App\Integrations\Drivers\Driver;
use App\Integrations\Support\Result;
use App\Models\CommChannel;

class MockMailbox extends Driver implements Mailbox
{
    public function test(array $input = []): Result { return Result::ok('Mock: no mailboxes are read; replies are only logged.'); }

    public function fetch(CommChannel $mailbox, array $cursor, int $limit = 100): array { return [[], $cursor]; }

    public function send(CommChannel $mailbox, string $to, string $subject, string $body, string $resLaId, ?string $fromName = null): ?string
    {
        $this->logMock('mailbox.send', ['from' => $mailbox->address, 'to' => $to, 'subject' => $subject]);

        return null;
    }
}
