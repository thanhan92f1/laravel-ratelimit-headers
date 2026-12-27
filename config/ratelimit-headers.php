<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Enable the RateLimit header fields
    |--------------------------------------------------------------------------
    |
    | When false the middleware behaves exactly like Laravel's own
    | ThrottleRequests middleware.
    |
    */

    'enabled' => env('RATELIMIT_HEADERS_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Replace the "throttle" middleware alias
    |--------------------------------------------------------------------------
    |
    | When true the service provider points the "throttle" alias at
    | ThrottleRequestsWithRateLimitHeaders, so existing "throttle:api" and
    | "throttle:60,1" routes gain the new fields without changes. The alias
    | is only replaced while it still points at Laravel's default
    | ThrottleRequests class; a Redis or custom throttle is left alone.
    |
    */

    'replace_throttle_middleware' => true,

    /*
    |--------------------------------------------------------------------------
    | Fields to emit
    |--------------------------------------------------------------------------
    |
    | "policy" is RateLimit-Policy (the quota and window of each policy) and
    | "ratelimit" is RateLimit (what is left right now).
    |
    */

    'fields' => [
        'policy' => true,
        'ratelimit' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Legacy headers
    |--------------------------------------------------------------------------
    |
    | "legacy_headers" keeps Laravel's X-RateLimit-Limit, X-RateLimit-Remaining
    | and X-RateLimit-Reset next to the new fields. Set it to false to send
    | only the IETF fields. "retry_after" controls Retry-After on 429
    | responses, which is a standard HTTP field and normally stays on.
    |
    */

    'legacy_headers' => env('RATELIMIT_HEADERS_LEGACY', true),

    'retry_after' => true,

    /*
    |--------------------------------------------------------------------------
    | Redirects
    |--------------------------------------------------------------------------
    |
    | The draft says servers SHOULD avoid RateLimit fields on 3xx responses,
    | because a low available quota could stop a client following the
    | redirect.
    |
    */

    'skip_redirects' => true,

    /*
    |--------------------------------------------------------------------------
    | Partition key
    |--------------------------------------------------------------------------
    |
    | When true, every RateLimit member carries a "pk" Byte Sequence: the
    | first 12 bytes of an HMAC-SHA256 of the limiter cache key, keyed with
    | the application key. It is opaque and stable per client, so a client
    | acting for several users can tell their quotas apart, but it does not
    | reveal the user id or IP address the key was built from.
    |
    */

    'partition_key' => false,

    /*
    |--------------------------------------------------------------------------
    | Policy name for unnamed limits
    |--------------------------------------------------------------------------
    |
    | Used for routes throttled with "throttle:60,1" rather than a named
    | limiter registered with RateLimiter::for().
    |
    */

    'default_policy' => 'default',

];
