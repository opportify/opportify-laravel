<?php

namespace Opportify\Laravel;

use Composer\InstalledVersions;
use Illuminate\Support\ServiceProvider;

class OpportifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/opportify.php', 'opportify');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/opportify.php' => $this->app->configPath('opportify.php'),
            ], 'opportify-config');
        }
    }

    /**
     * The installed package version, for the API User-Agent.
     */
    public static function version(): string
    {
        return InstalledVersions::isInstalled('opportify/laravel')
            ? (InstalledVersions::getPrettyVersion('opportify/laravel') ?? 'dev')
            : 'dev';
    }
}
