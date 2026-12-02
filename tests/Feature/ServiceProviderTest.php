<?php

namespace Opportify\Laravel\Tests\Feature;

use Illuminate\Support\ServiceProvider;
use Opportify\Laravel\OpportifyServiceProvider;
use Opportify\Laravel\Tests\TestCase;

final class ServiceProviderTest extends TestCase
{
    public function test_config_is_merged(): void
    {
        $this->assertSame(self::API_KEY, config('opportify.api_key'));
        $this->assertSame(3.0, config('opportify.timeout'));
    }

    public function test_config_can_be_published(): void
    {
        $paths = ServiceProvider::pathsToPublish(OpportifyServiceProvider::class, 'opportify-config');

        $this->assertCount(1, $paths);
        $this->assertFileExists((string) array_key_first($paths));
        $this->assertStringEndsWith('opportify.php', (string) array_values($paths)[0]);
    }

    public function test_version_is_a_string(): void
    {
        $this->assertNotSame('', OpportifyServiceProvider::version());
    }
}
