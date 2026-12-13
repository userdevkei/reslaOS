<?php

namespace App\Integrations\Drivers\Maps;

use App\Integrations\Contracts\MapsProvider;
use App\Integrations\Drivers\Driver;
use App\Integrations\Support\Result;

/** Deterministic fake coordinates around Nairobi so map screens work without a provider. */
class MockMaps extends Driver implements MapsProvider
{
    private const KNOWN = [
        'nairobi'   => [-1.286389, 36.817223],
        'kitengela' => [-1.473056, 36.961111],
        'mombasa'   => [-4.043477, 39.668206],
        'kisumu'    => [-0.091702, 34.767956],
        'nakuru'    => [-0.303099, 36.080026],
        'eldoret'   => [0.514277, 35.269779],
    ];

    public function geocode(string $address): Result
    {
        $needle = strtolower($address);
        $coords = null;
        foreach (self::KNOWN as $place => $point) {
            if (str_contains($needle, $place)) {
                $coords = $point;
                break;
            }
        }
        if (! $coords) {
            $h      = crc32($needle);
            $coords = [-1.286389 + (($h % 1000) / 10000), 36.817223 + ((intdiv($h, 1000) % 1000) / 10000)];
        }

        $data = ['formatted_address' => $address . ' (mock)', 'lat' => $coords[0], 'lng' => $coords[1], 'place_id' => 'mock-' . md5($needle)];
        $this->logMock('maps.geocode', ['address' => $address], $data);

        return Result::ok($data['formatted_address'], $data['place_id'], $data);
    }

    public function reverseGeocode(float $lat, float $lng): Result
    {
        $data = ['formatted_address' => sprintf('Near %.4f, %.4f (mock)', $lat, $lng), 'lat' => $lat, 'lng' => $lng, 'place_id' => null];
        $this->logMock('maps.reverse_geocode', compact('lat', 'lng'), $data);

        return Result::ok($data['formatted_address'], null, $data);
    }

    public function browserKey(): ?string
    {
        return null;
    }

    public function test(array $input = []): Result
    {
        return $this->geocode(trim((string) ($input['address'] ?? '')) ?: 'Nairobi, Kenya');
    }
}
