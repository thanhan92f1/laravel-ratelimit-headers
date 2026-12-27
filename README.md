# laravel-ratelimit-headers

[![CI](https://github.com/thanhan92f1/laravel-ratelimit-headers/actions/workflows/ci.yml/badge.svg)](https://github.com/thanhan92f1/laravel-ratelimit-headers/actions/workflows/ci.yml)

Laravel middleware that adds the IETF `RateLimit-Policy` and `RateLimit`
response header fields to routes protected by Laravel's `throttle`
middleware and named rate limiters (`RateLimiter::for`).

It implements
[draft-ietf-httpapi-ratelimit-headers-12](https://datatracker.ietf.org/doc/html/draft-ietf-httpapi-ratelimit-headers-12)
(20 November 2026), the current HTTPAPI working group draft, which uses
RFC 9651 Structured Field Lists:

```http
HTTP/1.1 200 OK
RateLimit-Policy: "login-1m";q=5;w=60, "login-1d";q=100;w=86400
RateLimit: "login-1m";a=4;w=60, "login-1d";a=99;w=86400
```

## Why

Laravel already sends `X-RateLimit-Limit`, `X-RateLimit-Remaining` and, on
`429`, `X-RateLimit-Reset` and `Retry-After`. Those headers are a de-facto
convention with a few problems:

* They describe only one limit. A limiter that returns several limits
  (`[Limit::perMinute(5), Limit::perDay(100)]`) produces one set of headers
  per limit and Laravel keeps whichever has the lowest remaining count, so
  clients never learn about the other limits.
* `X-RateLimit-Reset` is an absolute Unix timestamp, so it depends on the
  client's clock being right.
* Every API spells them differently, so generic HTTP clients cannot use
  them.

The IETF draft fixes this with two standard fields: `RateLimit-Policy`
lists every quota policy (quota and window), and `RateLimit` says how much
of each is left and for how many seconds (a relative value, no clock sync
needed). This package fills them in from the limiter state Laravel already
keeps, without changing how requests are counted or rejected.

## Requirements

* PHP 8.2, 8.3 or 8.4
* Laravel 11 or 12

## Installation

```bash
composer require thanhan92f1/laravel-ratelimit-headers
```

The service provider is auto-discovered. It points the `throttle`
middleware alias at
`LaravelRateLimitHeaders\Http\Middleware\ThrottleRequestsWithRateLimitHeaders`,
a subclass of Laravel's `ThrottleRequests`. Existing routes need no changes:

```php
// bootstrap/app.php: ->withMiddleware(fn ($middleware) => $middleware->throttleApi())
// or on a route:
Route::middleware('throttle:api')->get('/orders', OrderController::class);
```

Each GitHub release also ships a dist zip (built with `git archive`, without
tests or development files) and a `SHA256SUMS` file.

To publish the configuration file:

```bash
php artisan vendor:publish --tag=ratelimit-headers-config
```

If you prefer not to replace the alias, set `replace_throttle_middleware`
to `false` and use the class directly:

```php
use LaravelRateLimitHeaders\Http\Middleware\ThrottleRequestsWithRateLimitHeaders;

Route::middleware(ThrottleRequestsWithRateLimitHeaders::using('api'))->get('/orders', OrderController::class);
```

## Examples

### One limit

```php
RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)->by($request->user()?->id ?: $request->ip()));
```

First request:

```http
HTTP/1.1 200 OK
RateLimit-Policy: "api";q=60;w=60
RateLimit: "api";a=59;w=60
X-RateLimit-Limit: 60
X-RateLimit-Remaining: 59
```

Twenty seconds and 59 requests later the quota is used up:

```http
HTTP/1.1 429 Too Many Requests
RateLimit-Policy: "api";q=60;w=60
RateLimit: "api";a=0;w=40
Retry-After: 40
X-RateLimit-Limit: 60
X-RateLimit-Remaining: 0
X-RateLimit-Reset: 1798300840
```

### Several limits

```php
RateLimiter::for('login', fn (Request $request) => [
    Limit::perMinute(5)->by($request->input('email').'|'.$request->ip()),
    Limit::perDay(100)->by($request->ip()),
]);
```

```http
RateLimit-Policy: "login-1m";q=5;w=60, "login-1d";q=100;w=86400
RateLimit: "login-1m";a=4;w=60, "login-1d";a=99;w=86400
```

When the per-minute limit rejects a request, the `429` still describes both
policies, so the client can see that the daily quota is fine:

```http
HTTP/1.1 429 Too Many Requests
RateLimit: "login-1m";a=0;w=42, "login-1d";a=95;w=86158
Retry-After: 42
```

### Unnamed limits

`throttle:60,1` has no limiter name, so the policy is called `default`
(configurable with `default_policy`):

```http
RateLimit-Policy: "default";q=60;w=60
RateLimit: "default";a=59;w=60
```

## How the fields are built

| Field / parameter | Value |
| --- | --- |
| Policy identifier | The limiter name for a single limit. With several limits, the name plus a window suffix (`login-1m`, `login-1h`, `login-1d`, `login-90s`); later limits with the same window get `-2`, `-3`. Always serialized as a String. Bytes outside printable ASCII are replaced with `_`. |
| `RateLimit-Policy` `q` | `maxAttempts` of the limit |
| `RateLimit-Policy` `w` | `decaySeconds` of the limit |
| `RateLimit` `a` | Attempts left in the current window, after counting this request |
| `RateLimit` `w` | Seconds until the current window ends; the full window if nothing has been counted yet |
| `RateLimit` `pk` | Only with `partition_key` enabled: an opaque per-client key (see below) |
| `qu` | Omitted: Laravel counts requests, which is the draft's default unit |

`Limit::none()` produces no fields. Inside an array of limits it is skipped
and the remaining limits are described. A limiter that returns a response
(for example a `403`) also produces no fields.

The fields are added to successful responses, to Laravel's default `429`
and to custom `429` responses built with `Limit::response()`. Redirects
(`3xx`) are skipped by default, as the draft recommends.

If a route has two `throttle` middleware, their members are combined into
one field value.

### Custom policy names

```php
use LaravelRateLimitHeaders\Http\Middleware\ThrottleRequestsWithRateLimitHeaders;

// In a service provider's boot() method:
ThrottleRequestsWithRateLimitHeaders::namePoliciesUsing(
    fn (string $limiter, int $index, int $windowSeconds, int $count) => $count === 1 ? $limiter : $limiter.'-'.$index,
);
```

Keep names stable: the draft asks servers to keep `RateLimit-Policy`
consistent across responses.

## Configuration

`config/ratelimit-headers.php`:

| Key | Default | Meaning |
| --- | --- | --- |
| `enabled` | `true` (`RATELIMIT_HEADERS_ENABLED`) | Turn the new fields off; the middleware then behaves exactly like Laravel's. |
| `replace_throttle_middleware` | `true` | Point the `throttle` alias at this middleware. Only done while the alias still refers to Laravel's `ThrottleRequests`. |
| `fields.policy` | `true` | Emit `RateLimit-Policy`. |
| `fields.ratelimit` | `true` | Emit `RateLimit`. |
| `legacy_headers` | `true` (`RATELIMIT_HEADERS_LEGACY`) | Keep `X-RateLimit-Limit`, `X-RateLimit-Remaining`, `X-RateLimit-Reset`. Set to `false` to send only the IETF fields. |
| `retry_after` | `true` | Send `Retry-After` on `429` responses. |
| `skip_redirects` | `true` | Do not add the fields to `3xx` responses. |
| `partition_key` | `false` | Add a `pk` Byte Sequence to each `RateLimit` member. |
| `default_policy` | `"default"` | Policy name for `throttle:60,1` style limits. |

### Partition keys

The draft lets servers tell clients which quota partition a response
belongs to. With `partition_key` enabled, each `RateLimit` member gets
`pk=:...:`, the first 12 bytes of an HMAC-SHA256 of Laravel's limiter cache
key, keyed with `APP_KEY`:

```http
RateLimit: "api";a=59;w=60;pk=:3q2+7wAAAAAAAAAA:
```

It is stable for a given client and lets a client that acts for several
users track their quotas separately, but it does not reveal the user id or
IP address behind it. No `RateLimit-Partition` field is sent, so the key is
opaque to clients (draft section 4.2).

## Structured Field serializer

The package includes a small RFC 9651 (Structured Field Values for HTTP,
the successor of RFC 8941) serializer that you can use on its own. It
covers Lists, Dictionaries, Inner Lists, Parameters and the Integer,
Decimal, String, Token, Byte Sequence and Boolean bare item types, and
throws `SerializationException` instead of emitting an invalid value.

```php
use LaravelRateLimitHeaders\StructuredFields\{ByteSequence, InnerList, Item, Serializer, Token};

Serializer::list([
    new Item(new Token('sugar')),
    new Item('tea', ['hot' => true]),
]);                                                      // sugar, "tea";hot

Serializer::dictionary([
    'rating' => new Item(1.5),
    'feelings' => new InnerList([new Item(new Token('joy'))]),
    'raw' => new Item(new ByteSequence("\x01\x02")),
]);                                                      // rating=1.5, feelings=(joy), raw=:AQI=:
```

## Limitations

* **The draft may change.** It is an Internet-Draft, not an RFC. Earlier
  versions used different syntax (separate `RateLimit-Limit` /
  `RateLimit-Remaining` / `RateLimit-Reset` fields, and later `r` and `t`
  parameters, which draft 12 replaced with `a` and `w`). This package
  follows draft 12 and will track later drafts in new minor versions; pin
  the version if clients depend on the exact output.
* Only `ThrottleRequests` is supported. `ThrottleRequestsWithRedis` (enabled
  with `throttleWithRedis()`) keeps its own counters and is left untouched;
  the alias is not replaced in that case.
* The values are read from the cache after the request is counted. Under
  heavy concurrency another request may change the counter in between, so
  `a` is a close estimate, which the draft explicitly allows.
* `RateLimit-Partition`, the `c` (cost) parameter and the problem types
  from draft section 8 are not emitted by the middleware. `ServiceLimit`
  supports `c` if you build fields yourself.
* Laravel's fixed windows start at the first counted request. The package
  does not add jitter to `w` (draft section 9.5) or cap the ratio between
  `a` and `w` (section 5).
* Policy identifiers are always serialized as Strings (`"api"`), never as
  Tokens. The draft treats both forms as the same identifier.

## Development

```bash
composer install
composer test      # PHPUnit with Orchestra Testbench
composer analyse   # PHPStan level 8 with Larastan
composer lint      # Laravel Pint
```

## License

MIT. See [LICENSE](LICENSE).
