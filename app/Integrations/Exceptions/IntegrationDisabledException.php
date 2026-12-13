<?php

namespace App\Integrations\Exceptions;

use RuntimeException;

/** Connector not enabled/configured. API: 503 integration_disabled. */
class IntegrationDisabledException extends RuntimeException
{
}
