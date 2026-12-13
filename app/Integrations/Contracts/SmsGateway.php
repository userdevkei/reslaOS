<?php

namespace App\Integrations\Contracts;

use App\Integrations\Support\Result;

interface SmsGateway extends Testable
{
    /** @param string $to normalised international digits (2547XXXXXXXX). Result->id = provider message id. */
    public function send(string $to, string $message): Result;
}
