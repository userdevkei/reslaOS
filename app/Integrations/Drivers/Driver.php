<?php

namespace App\Integrations\Drivers;

use App\Integrations\Support\IntegrationHttp;
use App\Models\Integration;

abstract class Driver
{
    public function __construct(protected Integration $integration, protected IntegrationHttp $http) {}

    /** Log a mock call so mocks leave the same trail as real providers. */
    protected function logMock(string $operation, array $request = [], array $response = []): void
    {
        $this->http->log($this->integration, $operation, [
            'request'  => \App\Integrations\Support\Redactor::encode($request),
            'response' => \App\Integrations\Support\Redactor::encode($response),
        ]);
    }
}
