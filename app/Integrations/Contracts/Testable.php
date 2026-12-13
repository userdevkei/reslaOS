<?php

namespace App\Integrations\Contracts;

use App\Integrations\Support\Result;

interface Testable
{
    /** Cheapest call that proves credentials work. $input comes from the "Test" form. */
    public function test(array $input = []): Result;
}
