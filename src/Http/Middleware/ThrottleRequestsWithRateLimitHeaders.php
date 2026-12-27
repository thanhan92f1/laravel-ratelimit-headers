<?php

namespace LaravelRateLimitHeaders\Http\Middleware;

use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use LaravelRateLimitHeaders\PolicyId;
use LaravelRateLimitHeaders\QuotaPolicy;
use LaravelRateLimitHeaders\RateLimitFields;
use LaravelRateLimitHeaders\ServiceLimit;
use stdClass;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Drop-in replacement for Laravel's ThrottleRequests middleware that also
 * emits the RateLimit-Policy and RateLimit fields of
 * draft-ietf-httpapi-ratelimit-headers-12.
 *
 * Rate limiting itself is untouched: the parent class decides, counts and
 * throws exactly as before. This class only reads the limiter state after
 * the parent is done and describes it in the new fields.
 */
class ThrottleRequestsWithRateLimitHeaders extends ThrottleRequests
{
    /**
     * Custom policy naming callback, see namePoliciesUsing().
     *
     * @var (Closure(string, int, int, int): string)|null
     */
    protected static ?Closure $policyNamer = null;

    /**
     * Name of the named limiter being handled, null for "throttle:60,1".
     */
    protected ?string $currentLimiterName = null;

    /**
     * Decide how policies are named.
     *
     * The callback receives the limiter name, the index of the limit within
     * the limiter's result (Limit::none() entries are skipped), the window in
     * seconds and the number of limits, and returns the policy identifier.
     * Pass null to restore the default naming.
     *
     * @param  (Closure(string, int, int, int): string)|null  $callback
     */
    public static function namePoliciesUsing(?Closure $callback): void
    {
        static::$policyNamer = $callback;
    }

    /**
     * The default policy name: the limiter name for a single limit, and the
     * limiter name plus a window suffix ("login-1m", "login-1d") when the
     * limiter returns several limits.
     */
    public static function defaultPolicyName(string $limiter, int $index, int $windowSeconds, int $count): string
    {
        if ($count <= 1) {
            return $limiter;
        }

        return $limiter.'-'.self::windowLabel($windowSeconds);
    }

    /**
     * A compact label for a window: 1s, 90s, 1m, 15m, 1h, 1d.
     */
    public static function windowLabel(int $seconds): string
    {
        foreach (['d' => 86400, 'h' => 3600, 'm' => 60] as $suffix => $size) {
            if ($seconds >= $size && $seconds % $size === 0) {
                return intdiv($seconds, $size).$suffix;
            }
        }

        return $seconds.'s';
    }

    /**
     * @param  Request  $request
     * @param  string  $limiterName
     * @return Response
     */
    protected function handleRequestUsingNamedLimiter($request, Closure $next, $limiterName, Closure $limiter)
    {
        $previous = $this->currentLimiterName;
        $this->currentLimiterName = (string) $limiterName;

        try {
            return parent::handleRequestUsingNamedLimiter($request, $next, $limiterName, $limiter);
        } finally {
            $this->currentLimiterName = $previous;
        }
    }

    /**
     * @param  Request  $request
     * @param  array<mixed>  $limits
     * @return Response
     */
    protected function handleRequest($request, Closure $next, array $limits)
    {
        if (! $this->enabled()) {
            return parent::handleRequest($request, $next, $limits);
        }

        $name = $this->currentLimiterName ?? $this->configString('default_policy', 'default');

        try {
            $response = parent::handleRequest($request, $next, $limits);
        } catch (Throwable $e) {
            // The parent throws ThrottleRequestsException for Laravel's own
            // 429, or HttpResponseException when Limit::response() is used.
            if ($e instanceof ThrottleRequestsException) {
                $e->setHeaders($this->withFields($e->getHeaders(), $limits, $name));
            } elseif ($e instanceof HttpResponseException) {
                $this->addFieldsToResponse($e->getResponse(), $limits, $name);
            }

            throw $e;
        }

        return $this->addFieldsToResponse($response, $limits, $name);
    }

    /**
     * Filter Laravel's legacy headers according to the configuration.
     *
     * @param  int  $maxAttempts
     * @param  int  $remainingAttempts
     * @param  int|null  $retryAfter
     * @return array<array-key, mixed>
     */
    protected function getHeaders($maxAttempts, $remainingAttempts, $retryAfter = null, ?Response $response = null)
    {
        $headers = parent::getHeaders($maxAttempts, $remainingAttempts, $retryAfter, $response);

        if (! $this->enabled()) {
            return $headers;
        }

        if (! $this->configBool('legacy_headers', true)) {
            unset($headers['X-RateLimit-Limit'], $headers['X-RateLimit-Remaining'], $headers['X-RateLimit-Reset']);
        }

        if (! $this->configBool('retry_after', true)) {
            unset($headers['Retry-After']);
        }

        return $headers;
    }

    /**
     * Add the fields to a response, unless it is a redirect.
     *
     * @param  array<mixed>  $limits
     */
    protected function addFieldsToResponse(Response $response, array $limits, string $limiterName): Response
    {
        if ($response->isRedirection() && $this->configBool('skip_redirects', true)) {
            return $response;
        }

        foreach ($this->fieldValues($limits, $limiterName) as $field => $value) {
            $response->headers->set($field, RateLimitFields::combine($response->headers->get($field), $value));
        }

        return $response;
    }

    /**
     * Merge the fields into an exception's header array.
     *
     * @param  array<array-key, mixed>  $headers
     * @param  array<mixed>  $limits
     * @return array<array-key, mixed>
     */
    protected function withFields(array $headers, array $limits, string $limiterName): array
    {
        foreach ($this->fieldValues($limits, $limiterName) as $field => $value) {
            $existing = $headers[$field] ?? null;
            $headers[$field] = RateLimitFields::combine(is_string($existing) ? $existing : null, $value);
        }

        return $headers;
    }

    /**
     * Serialized field values keyed by field name.
     *
     * @param  array<mixed>  $limits
     * @return array<string, string>
     */
    protected function fieldValues(array $limits, string $limiterName): array
    {
        [$policies, $serviceLimits] = $this->describe($limits, $limiterName);

        if ($policies === []) {
            return [];
        }

        $fields = [];

        if ($this->configBool('fields.policy', true)) {
            $fields[RateLimitFields::POLICY] = RateLimitFields::policy($policies);
        }

        if ($this->configBool('fields.ratelimit', true)) {
            $fields[RateLimitFields::RATELIMIT] = RateLimitFields::rateLimit($serviceLimits);
        }

        return $fields;
    }

    /**
     * Read the current limiter state for every limit.
     *
     * @param  array<mixed>  $limits
     * @return array{0: list<QuotaPolicy>, 1: list<ServiceLimit>}
     */
    protected function describe(array $limits, string $limiterName): array
    {
        $usable = [];

        foreach ($limits as $limit) {
            if (! $limit instanceof stdClass) {
                continue;
            }

            $key = $limit->key ?? null;
            $max = $limit->maxAttempts ?? null;
            $decay = $limit->decaySeconds ?? null;

            if (! is_string($key) || ! is_numeric($max) || ! is_numeric($decay)) {
                continue;
            }

            // Limit::none() inside an array of limits: nothing to advertise.
            if ((int) $max >= PHP_INT_MAX) {
                continue;
            }

            $usable[] = [$key, max(0, (int) $max), max(0, (int) round((float) $decay))];
        }

        $base = PolicyId::sanitize($limiterName, $this->configString('default_policy', 'default'));
        $count = count($usable);
        $seen = [];
        $policies = [];
        $serviceLimits = [];

        foreach ($usable as $index => [$key, $max, $decay]) {
            $id = $this->uniqueId($this->policyName($base, $index, $decay, $count), $seen);

            $attempts = $this->limiter->attempts($key);
            $attempts = is_numeric($attempts) ? (int) $attempts : 0;
            $available = max(0, min($max, $max - $attempts));
            $window = $attempts > 0 ? max(0, $this->limiter->availableIn($key)) : $decay;

            $policies[] = new QuotaPolicy($id, $max, $decay > 0 ? $decay : null);
            $serviceLimits[] = new ServiceLimit($id, $available, $window, $this->partitionKey($key));
        }

        return [$policies, $serviceLimits];
    }

    protected function policyName(string $limiterName, int $index, int $windowSeconds, int $count): string
    {
        $namer = static::$policyNamer;

        $name = $namer !== null
            ? $namer($limiterName, $index, $windowSeconds, $count)
            : static::defaultPolicyName($limiterName, $index, $windowSeconds, $count);

        return PolicyId::sanitize($name, $limiterName);
    }

    /**
     * Opaque partition key for a limiter cache key, or null when disabled.
     */
    protected function partitionKey(string $cacheKey): ?string
    {
        if (! $this->configBool('partition_key', false)) {
            return null;
        }

        $secret = config('app.key');

        if (! is_string($secret) || $secret === '') {
            return null;
        }

        return substr(hash_hmac('sha256', 'ratelimit-pk|'.$cacheKey, $secret, true), 0, 12);
    }

    protected function enabled(): bool
    {
        return $this->configBool('enabled', true);
    }

    protected function configBool(string $key, bool $default): bool
    {
        $value = config('ratelimit-headers.'.$key, $default);

        if (is_bool($value)) {
            return $value;
        }

        if (is_string($value) || is_int($value)) {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN);
        }

        return $default;
    }

    protected function configString(string $key, string $default): string
    {
        $value = config('ratelimit-headers.'.$key, $default);

        return is_string($value) && $value !== '' ? $value : $default;
    }

    /**
     * Keep identifiers unique under case-insensitive comparison by adding
     * "-2", "-3", ... to later duplicates.
     *
     * @param  array<string, true>  $seen
     */
    private function uniqueId(string $id, array &$seen): string
    {
        $candidate = $id;
        $suffix = 1;

        while (isset($seen[PolicyId::normalize($candidate)])) {
            $suffix++;
            $candidate = $id.'-'.$suffix;
        }

        $seen[PolicyId::normalize($candidate)] = true;

        return $candidate;
    }
}
