<?php

namespace App\Integrations\Support;

/** Removes credentials from anything written to integration logs. */
final class Redactor
{
    private const KEYS = [
        'password', 'secret', 'token', 'access_token', 'refresh_token', 'passkey', 'api_key', 'apikey',
        'consumer_key', 'consumer_secret', 'client_secret', 'app_secret', 'authorization', 'key', 'server_key', 'cmckey',
    ];

    private const MAX = 10000;

    public static function data(mixed $data): mixed
    {
        if (! is_array($data)) {
            return $data;
        }

        foreach ($data as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::KEYS, true)) {
                $data[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $data[$key] = self::data($value);
            }
        }

        return $data;
    }

    /** Redacts JSON text when possible, otherwise truncates raw text. */
    public static function text(?string $text): ?string
    {
        if ($text === null || $text === '') {
            return $text;
        }

        $decoded = json_decode($text, true);
        if (is_array($decoded)) {
            $text = json_encode(self::data($decoded), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        return mb_strlen($text) > self::MAX ? mb_substr($text, 0, self::MAX) . "\n…[truncated]" : $text;
    }

    public static function encode(mixed $data): ?string
    {
        if ($data === null || $data === []) {
            return null;
        }

        return self::text(json_encode(self::data($data), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
}
