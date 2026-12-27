<?php

namespace LaravelRateLimitHeaders\StructuredFields;

/**
 * Serializer for the subset of RFC 9651 (Structured Field Values for HTTP,
 * which obsoletes RFC 8941) that rate limit headers need: Lists,
 * Dictionaries, Inner Lists, Items and Parameters with Integer, Decimal,
 * String, Token, Byte Sequence and Boolean bare items.
 *
 * Every method either returns a valid field value or throws a
 * SerializationException; it never emits something a strict parser would
 * reject. Date and Display String bare items are not supported.
 */
final class Serializer
{
    public const INTEGER_MAX = 999_999_999_999_999;

    public const DECIMAL_INTEGER_MAX = 999_999_999_999;

    /**
     * Serialize a List (RFC 9651 section 4.1.1).
     *
     * @param  iterable<Item|InnerList>  $members
     */
    public static function list(iterable $members): string
    {
        $out = [];

        foreach ($members as $member) {
            $out[] = self::member($member);
        }

        return implode(', ', $out);
    }

    /**
     * Serialize a Dictionary (RFC 9651 section 4.1.2).
     *
     * @param  iterable<string, Item|InnerList>  $members
     */
    public static function dictionary(iterable $members): string
    {
        $out = [];

        foreach ($members as $key => $member) {
            $entry = self::key((string) $key);

            if ($member instanceof Item && $member->value === true) {
                $entry .= self::parameters($member->parameters);
            } else {
                $entry .= '='.self::member($member);
            }

            $out[] = $entry;
        }

        return implode(', ', $out);
    }

    /**
     * Serialize an Item (RFC 9651 section 4.1.3).
     */
    public static function item(Item $item): string
    {
        return self::bareItem($item->value).self::parameters($item->parameters);
    }

    /**
     * Serialize an Inner List (RFC 9651 section 4.1.1.1).
     */
    public static function innerList(InnerList $list): string
    {
        $out = [];

        foreach ($list->items as $item) {
            if (! $item instanceof Item) {
                throw SerializationException::invalid('inner list member', $item);
            }

            $out[] = self::item($item);
        }

        return '('.implode(' ', $out).')'.self::parameters($list->parameters);
    }

    /**
     * Serialize Parameters (RFC 9651 section 4.1.1.2).
     *
     * @param  iterable<string, int|float|string|bool|Token|ByteSequence>  $parameters
     */
    public static function parameters(iterable $parameters): string
    {
        $out = '';

        foreach ($parameters as $key => $value) {
            $out .= ';'.self::key((string) $key);

            if ($value !== true) {
                $out .= '='.self::bareItem($value);
            }
        }

        return $out;
    }

    /**
     * Serialize a Key (RFC 9651 section 4.1.1.3).
     */
    public static function key(string $key): string
    {
        if (preg_match('/\A[a-z*][a-z0-9_\-.*]*\z/', $key) !== 1) {
            throw SerializationException::invalid('key', $key);
        }

        return $key;
    }

    /**
     * Serialize a bare item (RFC 9651 section 4.1.3.1).
     */
    public static function bareItem(mixed $value): string
    {
        return match (true) {
            is_int($value) => self::integer($value),
            is_float($value) => self::decimal($value),
            is_string($value) => self::string($value),
            is_bool($value) => $value ? '?1' : '?0',
            $value instanceof Token => $value->value,
            $value instanceof ByteSequence => ':'.base64_encode($value->bytes).':',
            default => throw SerializationException::invalid('bare item', $value),
        };
    }

    /**
     * Serialize an Integer (RFC 9651 section 4.1.4).
     */
    public static function integer(int $value): string
    {
        if ($value > self::INTEGER_MAX || $value < -self::INTEGER_MAX) {
            throw SerializationException::invalid('integer (out of range)', $value);
        }

        return (string) $value;
    }

    /**
     * Serialize a Decimal (RFC 9651 section 4.1.5).
     *
     * The value is rounded to three fractional digits, ties to even.
     */
    public static function decimal(float $value): string
    {
        if (is_nan($value) || is_infinite($value)) {
            throw SerializationException::invalid('decimal', $value);
        }

        $rounded = round($value, 3, PHP_ROUND_HALF_EVEN);

        if (abs($rounded) >= self::DECIMAL_INTEGER_MAX + 1) {
            throw SerializationException::invalid('decimal (out of range)', $value);
        }

        $text = sprintf('%.3F', $rounded);
        $text = rtrim($text, '0');

        if (str_ends_with($text, '.')) {
            $text .= '0';
        }

        return $text === '-0.0' ? '0.0' : $text;
    }

    /**
     * Serialize a String (RFC 9651 section 4.1.6).
     *
     * Only printable ASCII (0x20-0x7E) is allowed; backslash and double
     * quote are escaped.
     */
    public static function string(string $value): string
    {
        if (preg_match('/\A[\x20-\x7E]*\z/', $value) !== 1) {
            throw SerializationException::invalid('string (non-printable or non-ASCII)', $value);
        }

        return '"'.addcslashes($value, '"\\').'"';
    }

    private static function member(mixed $member): string
    {
        return match (true) {
            $member instanceof Item => self::item($member),
            $member instanceof InnerList => self::innerList($member),
            default => throw SerializationException::invalid('list member', $member),
        };
    }
}
