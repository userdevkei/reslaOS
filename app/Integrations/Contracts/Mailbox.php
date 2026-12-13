<?php

namespace App\Integrations\Contracts;

use App\Models\CommChannel;

/**
 * A staff mailbox provider. fetch() returns normalised messages newer than the cursor, oldest first:
 *   ['id', 'folder' => 'in'|'out', 'from', 'to' => [], 'cc' => [], 'subject', 'body', 'at' => Carbon, 'resla_id' => ?string]
 * plus the new cursor. send() returns the provider message id (or null when the provider gives none).
 */
interface Mailbox extends Testable
{
    /** @return array{0: array<int, array>, 1: array} */
    public function fetch(CommChannel $mailbox, array $cursor, int $limit = 100): array;

    public function send(CommChannel $mailbox, string $to, string $subject, string $body, string $resLaId, ?string $fromName = null): ?string;
}
