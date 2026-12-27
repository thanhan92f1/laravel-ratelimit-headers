<?php

namespace LaravelRateLimitHeaders\Tests\Unit;

use InvalidArgumentException;
use LaravelRateLimitHeaders\Http\Middleware\ThrottleRequestsWithRateLimitHeaders;
use LaravelRateLimitHeaders\PolicyId;
use LaravelRateLimitHeaders\QuotaPolicy;
use LaravelRateLimitHeaders\RateLimitFields;
use LaravelRateLimitHeaders\ServiceLimit;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RateLimitFieldsTest extends TestCase
{
    /**
     * @return array<string, array{0: int, 1: string}>
     */
    public static function windowLabels(): array
    {
        return [
            'zero' => [0, '0s'],
            'one second' => [1, '1s'],
            'seconds' => [59, '59s'],
            'one minute' => [60, '1m'],
            'not a whole minute' => [90, '90s'],
            'minutes' => [120, '2m'],
            'one hour' => [3600, '1h'],
            'not a whole hour' => [5400, '90m'],
            'one day' => [86400, '1d'],
            'week' => [604800, '7d'],
        ];
    }

    public function test_policy_field_matches_the_draft_example(): void
    {
        // draft-ietf-httpapi-ratelimit-headers-12, section 2 (identifiers
        // are emitted as Strings; burst and "burst" name the same policy).
        $this->assertSame(
            '"burst";q=100;w=60, "daily";q=1000;w=86400',
            RateLimitFields::policy([
                new QuotaPolicy('burst', 100, 60),
                new QuotaPolicy('daily', 1000, 86400),
            ]),
        );
    }

    public function test_ratelimit_field_matches_the_draft_example(): void
    {
        // Section 3.
        $this->assertSame('"default";a=50;w=30', RateLimitFields::rateLimit([new ServiceLimit('default', 50, 30)]));
    }

    public function test_partition_key_matches_the_draft_example(): void
    {
        // Section 4.2: "GET", 0x1F, "alice".
        $this->assertSame(
            '"api";a=99;w=60;pk=:R0VUH2FsaWNl:',
            RateLimitFields::rateLimit([new ServiceLimit('api', 99, 60, "GET\x1Falice")]),
        );
    }

    public function test_optional_parameters(): void
    {
        $this->assertSame(
            '"bandwidth";q=65536;qu="content-bytes";w=10;pk=:YQ==:',
            RateLimitFields::policy([new QuotaPolicy('bandwidth', 65536, 10, QuotaPolicy::UNIT_CONTENT_BYTES, 'a')]),
        );

        $this->assertSame(
            '"api";a=10;c=1',
            RateLimitFields::rateLimit([new ServiceLimit('api', 10, null, null, 1)]),
        );

        $this->assertSame('"q";q=0', RateLimitFields::policy([new QuotaPolicy('q', 0)]));
        $this->assertSame('"exhausted";a=0;w=0', RateLimitFields::rateLimit([new ServiceLimit('exhausted', 0, 0)]));
    }

    public function test_identifiers_are_escaped_as_strings(): void
    {
        $this->assertSame(
            '"say \\"hi\\"";q=1',
            RateLimitFields::policy([new QuotaPolicy('say "hi"', 1)]),
        );
    }

    public function test_duplicate_identifiers_are_rejected_case_insensitively(): void
    {
        $this->expectException(InvalidArgumentException::class);

        RateLimitFields::policy([new QuotaPolicy('Daily', 1), new QuotaPolicy('daily', 2)]);
    }

    public function test_duplicate_service_limits_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        RateLimitFields::rateLimit([new ServiceLimit('api', 1), new ServiceLimit('API', 2)]);
    }

    public function test_quota_must_not_be_negative(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new QuotaPolicy('api', -1);
    }

    public function test_policy_window_must_be_positive(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new QuotaPolicy('api', 1, 0);
    }

    public function test_quota_unit_must_not_be_empty(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new QuotaPolicy('api', 1, 60, '');
    }

    public function test_available_quota_must_not_be_negative(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ServiceLimit('api', -1);
    }

    public function test_effective_window_must_not_be_negative(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ServiceLimit('api', 1, -1);
    }

    public function test_cost_must_not_be_negative(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ServiceLimit('api', 1, 1, null, -1);
    }

    public function test_identifier_must_be_printable_ascii(): void
    {
        $this->assertFalse(PolicyId::isValid(''));
        $this->assertFalse(PolicyId::isValid("caf\u{e9}"));
        $this->assertTrue(PolicyId::isValid('api v2'));

        $this->expectException(InvalidArgumentException::class);

        new QuotaPolicy("caf\u{e9}", 1);
    }

    public function test_sanitize_replaces_unsupported_bytes(): void
    {
        $this->assertSame('caf__', PolicyId::sanitize("caf\u{e9}"));
        $this->assertSame('a_b', PolicyId::sanitize("a\tb"));
        $this->assertSame('default', PolicyId::sanitize(''));
        $this->assertSame('fallback', PolicyId::sanitize('', 'fallback'));
        $this->assertSame('daily', PolicyId::normalize('DAILY'));
    }

    public function test_combine_joins_list_values(): void
    {
        $this->assertSame('"a";a=1', RateLimitFields::combine(null, '"a";a=1'));
        $this->assertSame('"a";a=1', RateLimitFields::combine('  ', '"a";a=1'));
        $this->assertSame('"a";a=1', RateLimitFields::combine('"a";a=1', ''));
        $this->assertSame('"a";a=1, "b";a=2', RateLimitFields::combine('"a";a=1', '"b";a=2'));
    }

    #[DataProvider('windowLabels')]
    public function test_window_labels(int $seconds, string $label): void
    {
        $this->assertSame($label, ThrottleRequestsWithRateLimitHeaders::windowLabel($seconds));
    }

    public function test_default_policy_names(): void
    {
        $this->assertSame('api', ThrottleRequestsWithRateLimitHeaders::defaultPolicyName('api', 0, 60, 1));
        $this->assertSame('login-1m', ThrottleRequestsWithRateLimitHeaders::defaultPolicyName('login', 0, 60, 2));
        $this->assertSame('login-1d', ThrottleRequestsWithRateLimitHeaders::defaultPolicyName('login', 1, 86400, 2));
    }
}
