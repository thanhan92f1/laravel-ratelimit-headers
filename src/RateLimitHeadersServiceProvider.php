<?php

namespace LaravelRateLimitHeaders;

use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use LaravelRateLimitHeaders\Http\Middleware\ThrottleRequestsWithRateLimitHeaders;

class RateLimitHeadersServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/ratelimit-headers.php', 'ratelimit-headers');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/ratelimit-headers.php' => $this->app->configPath('ratelimit-headers.php'),
            ], 'ratelimit-headers-config');
        }

        $this->replaceThrottleAlias();

        // The HTTP kernel copies its middleware aliases to the router when it
        // is constructed, which may happen after this provider has booted.
        $this->app->afterResolving(HttpKernel::class, function (): void {
            $this->replaceThrottleAlias();
        });
    }

    /**
     * Point the "throttle" alias at the header-emitting middleware, but only
     * while it still refers to Laravel's default implementation.
     */
    protected function replaceThrottleAlias(): void
    {
        if (! config('ratelimit-headers.enabled', true) || ! config('ratelimit-headers.replace_throttle_middleware', true)) {
            return;
        }

        $router = $this->app->make(Router::class);
        $current = $router->getMiddleware()['throttle'] ?? null;

        if ($current === null || $current === ThrottleRequests::class) {
            $router->aliasMiddleware('throttle', ThrottleRequestsWithRateLimitHeaders::class);
        }
    }
}
