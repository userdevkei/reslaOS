<?php

namespace App\Integrations\Drivers\Maps;

use App\Integrations\Contracts\MapsProvider;
use App\Integrations\Drivers\Driver;
use App\Integrations\Support\Result;

class GoogleMaps extends Driver implements MapsProvider
{
    private const URL = 'https://maps.googleapis.com/maps/api/geocode/json';

    public function geocode(string $address): Result
    {
        return $this->lookup('maps.geocode', ['address' => $address, 'region' => $this->integration->setting('region', 'ke')]);
    }

    public function reverseGeocode(float $lat, float $lng): Result
    {
        return $this->lookup('maps.reverse_geocode', ['latlng' => "{$lat},{$lng}"]);
    }

    public function browserKey(): ?string
    {
        return $this->integration->setting('browser_key') ?: null;
    }

    public function test(array $input = []): Result
    {
        return $this->geocode(trim((string) ($input['address'] ?? '')) ?: 'Nairobi, Kenya');
    }

    private function lookup(string $operation, array $query): Result
    {
        $response = $this->http->send($this->integration, $operation, 'GET', self::URL, [
            'query' => $query + ['key' => (string) $this->integration->setting('server_key')],
        ]);

        $status = $response->json('status');
        if ($status !== 'OK') {
            return Result::fail($status === 'ZERO_RESULTS' ? 'No location found for that address.' : ($response->json('error_message') ?? (string) $status));
        }

        $first = $response->json('results.0');

        return Result::ok($first['formatted_address'], $first['place_id'] ?? null, [
            'formatted_address' => $first['formatted_address'],
            'lat'               => $first['geometry']['location']['lat'],
            'lng'               => $first['geometry']['location']['lng'],
            'place_id'          => $first['place_id'] ?? null,
        ]);
    }
}
