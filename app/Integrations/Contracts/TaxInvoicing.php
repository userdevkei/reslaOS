<?php

namespace App\Integrations\Contracts;

use App\Services\Finance\Etims\EtimsDriver;

/** eTIMS connector drivers: transmit(Invoice, payload) via EtimsService, plus "Test connection". */
interface TaxInvoicing extends Testable, EtimsDriver
{
}
