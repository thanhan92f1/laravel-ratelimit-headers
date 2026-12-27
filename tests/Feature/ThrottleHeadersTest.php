<?php

namespace LaravelRateLimitHeaders\Tests\Feature;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use LaravelRateLimitHeaders\Http\Middleware\ThrottleRequestsWithRateLimitHeaders;
use LaravelRateLimitHeaders\Tests\Fixtures\User;
use LaravelRateLimitHeaders\Tests\TestCase;
use Symfony\Component\HttpFoundation\Response;

class ThrottleHeadersTest extends TestCase
{
    private const IP_A = '192.0.2.10';

    private const IP_B = '198.51.100.7';

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeTime();

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(3)->by($request->ip()));

        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(2)->by('minute|'.$request->ip()),
            Limit::perDay(10)->by('day|'.$request->ip()),
        ]);

        RateLimiter::for('twin', fn (Request $request) => [
            Limit::perMinute(5)->by('shared'),
            Limit::perMinute(10)->by('ip|'.$request->ip()),
        ]);

        RateLimiter::for('users', function (Request $request) {
            $user = $request->user();

            return $user !== null
                ? Limit::perMinute(2)->by('user|'.$user->getAuthIdentifier())
                : Limit::perMinute(1)->by('guest|'.$request->ip());
        });

        RateLimiter::for('open', fn () => Limit::none());

        RateLimiter::for('mixed', fn (Request $request) => [
            Limit::none(),
            Limit::perHour(50)->by($request->ip()),
        ]);

        RateLimiter::for('custom', fn (Request $request) => Limit::perMinute(1)
            ->by($request->ip())
            ->response(fn (Request $request, array $headers) => response('slow down', 429, $headers)));

        RateLimiter::for('blocked', fn () => response('nope', 403));

        RateLimiter::for("caf\u{e9}", fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
    }

    public function test_the_throttle_alias_is_replaced(): void
    {
        $router = app(Router::class);

        $this->assertSame(ThrottleRequestsWithRateLimitHeaders::class, $router->getMiddleware()['throttle']);

        app(HttpKernel::class);

        $this->assertSame(ThrottleRequestsWithRateLimitHeaders::class, $router->getMiddleware()['throttle']);
    }

    public function test_emits_policy_and_ratelimit_fields(): void
    {
        $response = $this->fromIp(self::IP_A, '/api');

        $response->assertOk();
        $response->assertHeader('RateLimit-Policy', '"api";q=3;w=60');
        $response->assertHeader('RateLimit', '"api";a=2;w=60');
        $response->assertHeader('X-RateLimit-Limit', '3');
        $response->assertHeader('X-RateLimit-Remaining', '2');
    }

    public function test_available_quota_and_effective_window_decrease(): void
    {
        $this->fromIp(self::IP_A, '/api')->assertHeader('RateLimit', '"api";a=2;w=60');

        $this->travel(30)->seconds();
        $this->fromIp(self::IP_A, '/api')->assertHeader('RateLimit', '"api";a=1;w=30');

        $this->travel(20)->seconds();
        $this->fromIp(self::IP_A, '/api')->assertHeader('RateLimit', '"api";a=0;w=10');
    }

    public function test_too_many_requests_response_carries_the_fields(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->fromIp(self::IP_A, '/api')->assertOk();
        }

        $this->travel(15)->seconds();
        $response = $this->fromIp(self::IP_A, '/api');

        $response->assertStatus(429);
        $response->assertHeader('RateLimit-Policy', '"api";q=3;w=60');
        $response->assertHeader('RateLimit', '"api";a=0;w=45');
        $response->assertHeader('Retry-After', '45');
        $response->assertHeader('X-RateLimit-Remaining', '0');
        $response->assertHeader('X-RateLimit-Reset');
    }

    public function test_quota_is_restored_after_the_window(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->fromIp(self::IP_A, '/api');
        }

        $this->travel(61)->seconds();

        $this->fromIp(self::IP_A, '/api')
            ->assertOk()
            ->assertHeader('RateLimit', '"api";a=2;w=60');
    }

    public function test_keys_are_per_ip(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->fromIp(self::IP_A, '/api');
        }

        $this->fromIp(self::IP_A, '/api')->assertStatus(429);

        $this->fromIp(self::IP_B, '/api')
            ->assertOk()
            ->assertHeader('RateLimit', '"api";a=2;w=60');
    }

    public function test_keys_are_per_user(): void
    {
        $alice = User::withId(1);
        $bob = User::withId(2);

        $this->actingAs($alice)->get('/users')->assertHeader('RateLimit', '"users";a=1;w=60');
        $this->actingAs($alice)->get('/users')->assertHeader('RateLimit', '"users";a=0;w=60');
        $this->actingAs($alice)->get('/users')
            ->assertStatus(429)
            ->assertHeader('RateLimit-Policy', '"users";q=2;w=60');

        $this->actingAs($bob)->get('/users')
            ->assertOk()
            ->assertHeader('RateLimit', '"users";a=1;w=60');
    }

    public function test_guests_and_users_can_have_different_quotas(): void
    {
        $this->fromIp(self::IP_A, '/users')->assertHeader('RateLimit-Policy', '"users";q=1;w=60');

        $this->actingAs(User::withId(7))->get('/users')->assertHeader('RateLimit-Policy', '"users";q=2;w=60');
    }

    public function test_multiple_limits_become_multiple_policies(): void
    {
        $response = $this->fromIp(self::IP_A, '/login');

        $response->assertOk();
        $response->assertHeader('RateLimit-Policy', '"login-1m";q=2;w=60, "login-1d";q=10;w=86400');
        $response->assertHeader('RateLimit', '"login-1m";a=1;w=60, "login-1d";a=9;w=86400');
    }

    public function test_multiple_limits_on_a_429_response(): void
    {
        $this->fromIp(self::IP_A, '/login');
        $this->fromIp(self::IP_A, '/login');

        $response = $this->fromIp(self::IP_A, '/login');

        // The per-minute limit is exhausted; the rejected request is not
        // counted against the daily limit.
        $response->assertStatus(429);
        $response->assertHeader('RateLimit', '"login-1m";a=0;w=60, "login-1d";a=8;w=86400');
        $response->assertHeader('Retry-After', '60');

        $this->travel(61)->seconds();

        $this->fromIp(self::IP_A, '/login')
            ->assertOk()
            ->assertHeader('RateLimit', '"login-1m";a=1;w=60, "login-1d";a=7;w=86339');
    }

    public function test_limits_with_the_same_window_get_unique_names(): void
    {
        $this->fromIp(self::IP_A, '/twin')
            ->assertHeader('RateLimit-Policy', '"twin-1m";q=5;w=60, "twin-1m-2";q=10;w=60')
            ->assertHeader('RateLimit', '"twin-1m";a=4;w=60, "twin-1m-2";a=9;w=60');
    }

    public function test_policy_names_can_be_customised(): void
    {
        ThrottleRequestsWithRateLimitHeaders::namePoliciesUsing(
            fn (string $limiter, int $index, int $window, int $count) => $limiter.'.'.$index.'.of.'.$count,
        );

        $this->fromIp(self::IP_A, '/login')
            ->assertHeader('RateLimit-Policy', '"login.0.of.2";q=2;w=60, "login.1.of.2";q=10;w=86400');
    }

    public function test_unlimited_limiter_emits_no_fields(): void
    {
        $response = $this->fromIp(self::IP_A, '/open');

        $response->assertOk();
        $response->assertHeaderMissing('RateLimit-Policy');
        $response->assertHeaderMissing('RateLimit');
        $response->assertHeaderMissing('X-RateLimit-Limit');
    }

    public function test_unlimited_entries_in_an_array_are_skipped(): void
    {
        $this->fromIp(self::IP_A, '/mixed')
            ->assertOk()
            ->assertHeader('RateLimit-Policy', '"mixed";q=50;w=3600')
            ->assertHeader('RateLimit', '"mixed";a=49;w=3600');
    }

    public function test_limiter_returning_a_response_emits_no_fields(): void
    {
        $this->fromIp(self::IP_A, '/blocked')
            ->assertStatus(403)
            ->assertHeaderMissing('RateLimit');
    }

    public function test_custom_429_response_from_limit_response_callback(): void
    {
        $this->fromIp(self::IP_A, '/custom')->assertHeader('RateLimit', '"custom";a=0;w=60');

        $response = $this->fromIp(self::IP_A, '/custom');

        $response->assertStatus(429);
        $this->assertSame('slow down', $response->getContent());
        $response->assertHeader('RateLimit', '"custom";a=0;w=60');
        $response->assertHeader('RateLimit-Policy', '"custom";q=1;w=60');
        $response->assertHeader('Retry-After', '60');
    }

    public function test_unnamed_throttle_uses_the_default_policy_name(): void
    {
        $this->fromIp(self::IP_A, '/plain')
            ->assertHeader('RateLimit-Policy', '"default";q=2;w=60')
            ->assertHeader('RateLimit', '"default";a=1;w=60');

        config()->set('ratelimit-headers.default_policy', 'global');

        $this->fromIp(self::IP_A, '/plain')->assertHeader('RateLimit', '"global";a=0;w=60');
        $this->fromIp(self::IP_A, '/plain')->assertStatus(429)->assertHeader('RateLimit', '"global";a=0;w=60');
    }

    public function test_limiter_names_are_sanitised(): void
    {
        $this->fromIp(self::IP_A, '/cafe')->assertHeader('RateLimit-Policy', '"caf__";q=5;w=60');
    }

    public function test_explicit_middleware_class_works_without_the_alias(): void
    {
        $this->fromIp(self::IP_A, '/explicit')
            ->assertOk()
            ->assertHeader('RateLimit', '"api";a=2;w=60');
    }

    public function test_nested_throttles_are_combined(): void
    {
        $this->fromIp(self::IP_A, '/nested')
            ->assertOk()
            ->assertHeader('RateLimit-Policy', '"login-1m";q=2;w=60, "login-1d";q=10;w=86400, "api";q=3;w=60')
            ->assertHeader('RateLimit', '"login-1m";a=1;w=60, "login-1d";a=9;w=86400, "api";a=2;w=60');
    }

    public function test_redirects_are_skipped_by_default(): void
    {
        $response = $this->fromIp(self::IP_A, '/redirect');

        $response->assertRedirect('/api');
        $response->assertHeaderMissing('RateLimit');
        $response->assertHeaderMissing('RateLimit-Policy');
    }

    public function test_redirects_can_carry_the_fields(): void
    {
        config()->set('ratelimit-headers.skip_redirects', false);

        $this->fromIp(self::IP_A, '/redirect')->assertHeader('RateLimit', '"api";a=2;w=60');
    }

    public function test_legacy_headers_can_be_replaced(): void
    {
        config()->set('ratelimit-headers.legacy_headers', false);

        $response = $this->fromIp(self::IP_A, '/custom');

        $response->assertHeader('RateLimit', '"custom";a=0;w=60');
        $response->assertHeaderMissing('X-RateLimit-Limit');
        $response->assertHeaderMissing('X-RateLimit-Remaining');

        $response = $this->fromIp(self::IP_A, '/custom');

        $response->assertStatus(429);
        $response->assertHeader('Retry-After', '60');
        $response->assertHeaderMissing('X-RateLimit-Reset');
        $response->assertHeaderMissing('X-RateLimit-Remaining');
    }

    public function test_legacy_headers_are_dropped_on_the_default_429_too(): void
    {
        config()->set('ratelimit-headers.legacy_headers', false);

        for ($i = 0; $i < 3; $i++) {
            $this->fromIp(self::IP_A, '/api');
        }

        $response = $this->fromIp(self::IP_A, '/api');

        $response->assertStatus(429);
        $response->assertHeader('RateLimit', '"api";a=0;w=60');
        $response->assertHeader('Retry-After', '60');
        $response->assertHeaderMissing('X-RateLimit-Limit');
        $response->assertHeaderMissing('X-RateLimit-Reset');
    }

    public function test_retry_after_can_be_disabled(): void
    {
        config()->set('ratelimit-headers.retry_after', false);

        $this->fromIp(self::IP_A, '/custom');

        $this->fromIp(self::IP_A, '/custom')
            ->assertStatus(429)
            ->assertHeaderMissing('Retry-After')
            ->assertHeader('RateLimit', '"custom";a=0;w=60');
    }

    public function test_individual_fields_can_be_disabled(): void
    {
        config()->set('ratelimit-headers.fields.policy', false);

        $this->fromIp(self::IP_A, '/api')
            ->assertHeaderMissing('RateLimit-Policy')
            ->assertHeader('RateLimit', '"api";a=2;w=60');

        config()->set('ratelimit-headers.fields.policy', true);
        config()->set('ratelimit-headers.fields.ratelimit', false);

        $this->fromIp(self::IP_A, '/api')
            ->assertHeader('RateLimit-Policy', '"api";q=3;w=60')
            ->assertHeaderMissing('RateLimit');
    }

    public function test_disabled_package_behaves_like_laravel(): void
    {
        config()->set('ratelimit-headers.enabled', false);

        $this->fromIp(self::IP_A, '/explicit')
            ->assertOk()
            ->assertHeaderMissing('RateLimit')
            ->assertHeader('X-RateLimit-Remaining', '2');
    }

    public function test_partition_key_is_opaque_and_per_client(): void
    {
        config()->set('ratelimit-headers.partition_key', true);

        [$firstAvailable, $firstKey] = $this->partitionedLimit(self::IP_A);
        [$secondAvailable, $secondKey] = $this->partitionedLimit(self::IP_A);
        [$otherAvailable, $otherKey] = $this->partitionedLimit(self::IP_B);

        $this->assertSame('2', $firstAvailable);
        $this->assertSame('1', $secondAvailable);
        $this->assertSame('2', $otherAvailable);
        $this->assertSame($firstKey, $secondKey);
        $this->assertNotSame($firstKey, $otherKey);
        $this->assertStringNotContainsString(self::IP_A, (string) base64_decode($firstKey, true));
    }

    public function test_after_callback_limits_only_count_matching_responses(): void
    {
        // @phpstan-ignore function.alreadyNarrowedType
        if (! method_exists(Limit::class, 'after')) {
            $this->markTestSkipped('Limit::after() needs Laravel 12.');
        }

        RateLimiter::for('failures', fn (Request $request) => Limit::perMinute(2)
            ->by($request->ip())
            ->after(fn (Response $response) => $response->getStatusCode() >= 400));

        $this->fromIp(self::IP_A, '/failures')->assertOk()->assertHeader('RateLimit', '"failures";a=2;w=60');
        $this->fromIp(self::IP_A, '/failures?fail=1')->assertStatus(422)->assertHeader('RateLimit', '"failures";a=1;w=60');
    }

    /**
     * @param  Router  $router
     */
    protected function defineRoutes($router): void
    {
        $ok = fn () => 'ok';

        $router->get('/api', $ok)->middleware('throttle:api');
        $router->get('/login', $ok)->middleware('throttle:login');
        $router->get('/twin', $ok)->middleware('throttle:twin');
        $router->get('/users', $ok)->middleware('throttle:users');
        $router->get('/open', $ok)->middleware('throttle:open');
        $router->get('/mixed', $ok)->middleware('throttle:mixed');
        $router->get('/custom', $ok)->middleware('throttle:custom');
        $router->get('/blocked', $ok)->middleware('throttle:blocked');
        $router->get('/plain', $ok)->middleware('throttle:2,1');
        $router->get('/cafe', $ok)->middleware("throttle:caf\u{e9}");
        $router->get('/explicit', $ok)->middleware(ThrottleRequestsWithRateLimitHeaders::using('api'));
        $router->get('/nested', $ok)->middleware(['throttle:api', 'throttle:login']);
        $router->get('/redirect', fn () => redirect('/api'))->middleware('throttle:api');
        $router->get('/failures', fn (Request $request) => $request->boolean('fail') ? response('bad', 422) : 'ok')
            ->middleware('throttle:failures');
    }

    /**
     * @return array{0: string, 1: string} available quota and base64 partition key
     */
    private function partitionedLimit(string $ip): array
    {
        $header = (string) $this->fromIp($ip, '/api')->baseResponse->headers->get('RateLimit');

        if (preg_match('/\A"api";a=(\d+);w=60;pk=:([A-Za-z0-9+\/]{16}):\z/', $header, $matches) !== 1) {
            $this->fail('Unexpected RateLimit field: '.$header);
        }

        return [$matches[1], $matches[2]];
    }

    /**
     * @return TestResponse<Response>
     */
    private function fromIp(string $ip, string $uri): TestResponse
    {
        return $this->call('GET', $uri, [], [], [], ['REMOTE_ADDR' => $ip]);
    }
}
