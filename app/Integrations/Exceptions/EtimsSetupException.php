<?php

namespace App\Integrations\Exceptions;

/** eTIMS cannot run at all (no device, no PIN, no item classification): a set-up problem, not a problem with one invoice. */
class EtimsSetupException extends IntegrationException
{
}
