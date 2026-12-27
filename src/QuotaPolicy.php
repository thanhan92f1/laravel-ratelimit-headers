<?php

namespace LaravelRateLimitHeaders;

use InvalidArgumentException;
use LaravelRateLimitHeaders\StructuredFields\ByteSequence;
use LaravelRateLimitHeaders\StructuredFields\Item;

/**
 * One member of the RateLimit-Policy field
 * (draft-ietf-httpapi-ratelimit-headers-12, section 2.1).
 *
 * Serialized as `"<id>";q=<quota>[;qu="<unit>"][;w=<window>][;pk=:<bytes>:]`.
 */
final class QuotaPolicy
{
    public const UNIT_REQUESTS = 'requests';

    public const UNIT_CONTENT_BYTES = 'content-bytes';

    public const UNIT_CONCURRENT_REQUESTS = 'concurrent-requests';

    /**
     * @param  string  $id  policy identifier, compared case-insensitively
     * @param  int  $quota  the "q" parameter: quota units allocated by the policy
     * @param  int|null  $window  the "w" parameter: time window in seconds, at least 1
     * @param  string|null  $unit  the "qu" parameter; null means the default ("requests") and is omitted
     * @param  string|null  $partitionKey  the "pk" parameter as raw bytes
     */
    public function __construct(
        public readonly string $id,
        public readonly int $quota,
        public readonly ?int $window = null,
        public readonly ?string $unit = null,
        public readonly ?string $partitionKey = null,
    ) {
        PolicyId::assertValid($id);

        if ($quota < 0) {
            throw new InvalidArgumentException('The "q" parameter must be a non-negative integer.');
        }

        if ($window !== null && $window < 1) {
            throw new InvalidArgumentException('The "w" parameter of a quota policy must be a positive integer.');
        }

        if ($unit === '') {
            throw new InvalidArgumentException('The "qu" parameter must not be empty.');
        }
    }

    public function toItem(): Item
    {
        $parameters = ['q' => $this->quota];

        if ($this->unit !== null) {
            $parameters['qu'] = $this->unit;
        }

        if ($this->window !== null) {
            $parameters['w'] = $this->window;
        }

        if ($this->partitionKey !== null) {
            $parameters['pk'] = new ByteSequence($this->partitionKey);
        }

        return new Item($this->id, $parameters);
    }
}
