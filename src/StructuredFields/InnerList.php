<?php

namespace LaravelRateLimitHeaders\StructuredFields;

/**
 * An RFC 9651 Inner List: a parenthesised list of Items with optional
 * parameters (section 3.1.1), e.g. `("foo" "bar");lvl=5`.
 */
final class InnerList
{
    /**
     * @param  list<Item>  $items
     * @param  array<string, int|float|string|bool|Token|ByteSequence>  $parameters
     */
    public function __construct(
        public readonly array $items = [],
        public readonly array $parameters = [],
    ) {
        Serializer::parameters($parameters);
    }
}
