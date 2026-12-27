<?php

namespace LaravelRateLimitHeaders\StructuredFields;

use InvalidArgumentException;

/**
 * Thrown when a value cannot be represented as an RFC 9651 Structured Field.
 */
class SerializationException extends InvalidArgumentException
{
    public static function invalid(string $what, mixed $value): self
    {
        $shown = is_scalar($value) ? var_export($value, true) : get_debug_type($value);

        return new self('Invalid '.$what.': '.$shown);
    }
}
