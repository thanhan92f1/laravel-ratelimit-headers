<?php

namespace LaravelRateLimitHeaders;

use InvalidArgumentException;
use LaravelRateLimitHeaders\StructuredFields\Serializer;

/**
 * Builds the RateLimit-Policy and RateLimit field values.
 */
final class RateLimitFields
{
    public const POLICY = 'RateLimit-Policy';

    public const RATELIMIT = 'RateLimit';

    /**
     * Serialize the RateLimit-Policy field value.
     *
     * @param  iterable<QuotaPolicy>  $policies
     */
    public static function policy(iterable $policies): string
    {
        $items = [];
        $seen = [];

        foreach ($policies as $policy) {
            self::guardDuplicate($seen, $policy->id);
            $items[] = $policy->toItem();
        }

        return Serializer::list($items);
    }

    /**
     * Serialize the RateLimit field value.
     *
     * @param  iterable<ServiceLimit>  $limits
     */
    public static function rateLimit(iterable $limits): string
    {
        $items = [];
        $seen = [];

        foreach ($limits as $limit) {
            self::guardDuplicate($seen, $limit->id);
            $items[] = $limit->toItem();
        }

        return Serializer::list($items);
    }

    /**
     * Join two serialized List field values (RFC 9110 section 5.3 allows
     * combining field lines with a comma).
     */
    public static function combine(?string $existing, string $addition): string
    {
        if ($existing === null || trim($existing) === '') {
            return $addition;
        }

        if (trim($addition) === '') {
            return $existing;
        }

        return $existing.', '.$addition;
    }

    /**
     * The draft forbids two members whose identifiers are equal when
     * compared case-insensitively.
     *
     * @param  array<string, true>  $seen
     */
    private static function guardDuplicate(array &$seen, string $id): void
    {
        $key = PolicyId::normalize($id);

        if (isset($seen[$key])) {
            throw new InvalidArgumentException('Duplicate policy identifier '.json_encode($id).'.');
        }

        $seen[$key] = true;
    }
}
