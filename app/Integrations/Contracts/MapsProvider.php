<?php

namespace App\Integrations\Contracts;

use App\Integrations\Support\Result;

interface MapsProvider extends Testable
{
    /** Result->data: formatted_address, lat, lng, place_id */
    public function geocode(string $address): Result;

    public function reverseGeocode(float $lat, float $lng): Result;

    /** Public key for the browser map widget (null if not configured). */
    public function browserKey(): ?string;
}
