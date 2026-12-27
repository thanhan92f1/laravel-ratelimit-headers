<?php

namespace LaravelRateLimitHeaders;

use InvalidArgumentException;
use LaravelRateLimitHeaders\StructuredFields\ByteSequence;
use LaravelRateLimitHeaders\StructuredFields\Item;

/**
 * One member of the RateLimit field
 * (draft-ietf-httpapi-ratelimit-headers-12, section 3.1).
 *
 * Serialized as `"<id>";a=<available>[;w=<window>][;pk=:<bytes>:][;c=<cost>]`.
 */
final class ServiceLimit
{
    /**
     * @param  string  $id  identifier of the quota policy this limit belongs to
     * @param  int  $available  the "a" parameter: available quota units
     * @param  int|null  $window  the "w" parameter: effective window in seconds
     * @param  string|null  $partitionKey  the "pk" parameter as raw bytes
     * @param  int|null  $cost  the "c" parameter: cost of this request in quota units
     */
    public function __construct(
        public readonly string $id,
        public readonly int $available,
        public readonly ?int $window = null,
        public readonly ?string $partitionKey = null,
        public readonly ?int $cost = null,
    ) {
        PolicyId::assertValid($id);

        if ($available < 0) {
            throw new InvalidArgumentException('The "a" parameter must be a non-negative integer.');
        }

        if ($window !== null && $window < 0) {
            throw new InvalidArgumentException('The "w" parameter must be a non-negative integer.');
        }

        if ($cost !== null && $cost < 0) {
            throw new InvalidArgumentException('The "c" parameter must be a non-negative integer.');
        }
    }

    public function toItem(): Item
    {
        $parameters = ['a' => $this->available];

        if ($this->window !== null) {
            $parameters['w'] = $this->window;
        }

        if ($this->partitionKey !== null) {
            $parameters['pk'] = new ByteSequence($this->partitionKey);
        }

        if ($this->cost !== null) {
            $parameters['c'] = $this->cost;
        }

        return new Item($this->id, $parameters);
    }
}
