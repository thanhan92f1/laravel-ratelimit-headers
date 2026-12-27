<?php

namespace LaravelRateLimitHeaders\Tests;

use Illuminate\Foundation\Application;
use LaravelRateLimitHeaders\Http\Middleware\ThrottleRequestsWithRateLimitHeaders;
use LaravelRateLimitHeaders\RateLimitHeadersServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function tearDown(): void
    {
        ThrottleRequestsWithRateLimitHeaders::namePoliciesUsing(null);

        parent::tearDown();
    }

    /**
     * @param  Application  $app
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [RateLimitHeadersServiceProvider::class];
    }

    /**
     * @param  Application  $app
     */
    protected function defineEnvironment($app): void
    {
        $app['config']->set('cache.default', 'array');
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
    }
}
