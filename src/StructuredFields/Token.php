<?php

namespace LaravelRateLimitHeaders\StructuredFields;

use Stringable;

/**
 * An RFC 9651 Token (section 3.3.4), e.g. the "burst" in `burst;q=100`.
 *
 * Tokens are kept apart from Strings so the serializer knows which form to
 * emit: `burst` versus `"burst"`.
 */
final class Token implements Stringable
{
    public readonly string $value;

    public function __construct(string $value)
    {
        if (! self::isValid($value)) {
            throw SerializationException::invalid('token', $value);
        }

        $this->value = $value;
    }

    /**
     * Whether the value matches sf-token = ( ALPHA / "*" ) *( tchar / ":" / "/" ).
     */
    public static function isValid(string $value): bool
    {
        return preg_match('/\A[A-Za-z*][!#$%&\'*+\-.^_`|~0-9A-Za-z:\/]*\z/', $value) === 1;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
