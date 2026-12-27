<?php

namespace LaravelRateLimitHeaders\StructuredFields;

/**
 * An RFC 9651 Byte Sequence (section 3.3.5), serialized as `:base64:`.
 *
 * The constructor takes the raw (decoded) bytes.
 */
final class ByteSequence
{
    public readonly string $bytes;

    public function __construct(string $bytes)
    {
        $this->bytes = $bytes;
    }
}
