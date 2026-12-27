<?php

namespace LaravelRateLimitHeaders\StructuredFields;

/**
 * An RFC 9651 Item: a bare item plus optional parameters (section 3.3).
 *
 * Bare items map to PHP as follows: int => Integer, float => Decimal,
 * string => String, bool => Boolean, Token => Token and ByteSequence =>
 * Byte Sequence.
 */
final class Item
{
    /**
     * @param  array<string, int|float|string|bool|Token|ByteSequence>  $parameters
     */
    public function __construct(
        public readonly int|float|string|bool|Token|ByteSequence $value,
        public readonly array $parameters = [],
    ) {
        Serializer::parameters($parameters);
    }

    /**
     * Return a copy with one parameter added or replaced.
     */
    public function withParameter(string $key, int|float|string|bool|Token|ByteSequence $value): self
    {
        $parameters = $this->parameters;
        $parameters[$key] = $value;

        return new self($this->value, $parameters);
    }
}
