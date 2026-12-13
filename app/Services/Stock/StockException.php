<?php

namespace App\Services\Stock;

use Illuminate\Validation\ValidationException;

/** Business-rule failure while posting (insufficient stock, bad line…). Renders like a validation error. */
class StockException extends ValidationException
{
    public static function because(string $message, string $field = 'stock'): self
    {
        return static::withMessages([$field => $message]);
    }
}
