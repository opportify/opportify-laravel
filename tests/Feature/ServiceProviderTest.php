<?php

namespace Opportify\Laravel\Tests\Feature;

use Illuminate\Support\ServiceProvider;
use Opportify\Laravel\Facades\Opportify as OpportifyFacade;
use Opportify\Laravel\FraudProtection\FraudProtection;
use Opportify\Laravel\Opportify;
use Opportify\Laravel\OpportifyServiceProvider;
use Opportify\Laravel\Tests\TestCase;

final class ServiceProviderTest extends TestCase
{
    public function test_config_is_merged_with_safe_defaults(): void
    {
        $this->assertSame('monitor', config('opportify.fraud.mode'));
        $this->assertSame('highest', config('opportify.fraud.risk_level'));
        $this->assertFalse(config('opportify.browser_signals.enabled'));
        $this->assertSame(3.0, config('opportify.timeout'));
        $this->assertTrue(config('opportify.fraud.request_context'));
    }

    public function test_config_can_be_published(): void
    {
        $paths = ServiceProvider::pathsToPublish(OpportifyServiceProvider::class, 'opportify-config');

        $this->assertCount(1, $paths);
        $this->assertFileExists((string) array_key_first($paths));
        $this->assertStringEndsWith('opportify.php', (string) array_values($paths)[0]);
    }

    public function test_facade_resolves_scoped_services(): void
    {
        $this->assertInstanceOf(Opportify::class, OpportifyFacade::getFacadeRoot());
        $this->assertSame(OpportifyFacade::fraud(), $this->laravel()->make(FraudProtection::class));

        // Scoped instances are dropped between Octane requests and queued jobs.
        $before = $this->laravel()->make(FraudProtection::class);
        $this->laravel()->forgetScopedInstances();
        $this->assertNotSame($before, $this->laravel()->make(FraudProtection::class));
    }

    public function test_version_is_a_string(): void
    {
        $this->assertNotSame('', OpportifyServiceProvider::version());
    }
}
