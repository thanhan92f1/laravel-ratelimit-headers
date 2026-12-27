<?php

namespace LaravelRateLimitHeaders;

use InvalidArgumentException;

/**
 * Helpers for quota policy identifiers.
 *
 * Identifiers are always serialized as Structured Field Strings, so they
 * must be non-empty printable ASCII. The draft compares them
 * case-insensitively, which is what {@see PolicyId::normalize()} is for.
 */
final class PolicyId
{
    public static function isValid(string $id): bool
    {
        return preg_match('/\A[\x20-\x7E]+\z/', $id) === 1;
    }

    public static function assertValid(string $id): void
    {
        if (! self::isValid($id)) {
            throw new InvalidArgumentException('A policy identifier must be non-empty printable ASCII, got '.json_encode($id).'.');
        }
    }

    /**
     * Turn an arbitrary limiter name into a usable identifier by replacing
     * every byte outside printable ASCII with "_".
     */
    public static function sanitize(string $name, string $fallback = 'default'): string
    {
        $clean = (string) preg_replace('/[^\x20-\x7E]/', '_', $name);

        return $clean === '' ? $fallback : $clean;
    }

    /**
     * The comparison form: identifiers that differ only in case are equal.
     */
    public static function normalize(string $id): string
    {
        return strtolower($id);
    }
}
