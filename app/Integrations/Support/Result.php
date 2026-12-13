<?php

namespace App\Integrations\Support;

/** Uniform outcome of a provider call. */
final class Result
{
    public function __construct(
        public readonly bool $ok,
        public readonly string $message = '',
        public readonly ?string $id = null,
        public readonly array $data = [],
    ) {}

    public static function ok(string $message = 'OK', ?string $id = null, array $data = []): self
    {
        return new self(true, $message, $id, $data);
    }

    public static function fail(string $message, array $data = []): self
    {
        return new self(false, $message, null, $data);
    }
}
