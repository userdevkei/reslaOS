<?php

namespace App\Integrations\Exceptions;

use RuntimeException;

/** Provider unreachable or returned an error. API: 502 provider_error. */
class IntegrationException extends RuntimeException
{
}
