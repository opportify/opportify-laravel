<?php

namespace Opportify\Laravel\Tests;

use Opportify\Laravel\OpportifyServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected const API_KEY = 'test-key-placeholder';

    /**
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [OpportifyServiceProvider::class];
    }

    /**
     * @return array<string, class-string>
     */
    protected function getPackageAliases($app): array
    {
        return ['Opportify' => \Opportify\Laravel\Facades\Opportify::class];
    }

    /**
     * The application, typed as non-null for static analysis.
     */
    protected function laravel(): \Illuminate\Foundation\Application
    {
        $this->assertNotNull($this->app);

        return $this->app;
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.url', 'https://www.example.com');
        $app['config']->set('cache.default', 'array');
        $app['config']->set('opportify.api_key', self::API_KEY);
    }

    /**
     * A Fraud Protection response body.
     *
     * @param  list<string>  $factors
     * @return array<string, mixed>
     */
    protected static function fraudBody(int $score = 300, string $level = 'low', array $factors = []): array
    {
        return ['score' => $score, 'level' => $level, 'factors' => $factors];
    }
}
