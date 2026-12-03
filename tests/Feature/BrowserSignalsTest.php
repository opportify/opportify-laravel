<?php

namespace Opportify\Laravel\Tests\Feature;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Mockery;
use Mockery\MockInterface;
use Opportify\Laravel\BrowserSignals\BrowserSignals;
use Opportify\Laravel\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

final class BrowserSignalsTest extends TestCase
{
    private const PUBLIC_KEY = 'pk_test_placeholder';

    private const LATEST = 'https://cdn.opportify.ai/f/v1.6.0.min.js';

    private function enable(): void
    {
        config(['opportify.browser_signals.enabled' => true, 'opportify.browser_signals.public_key' => self::PUBLIC_KEY]);
    }

    private function fakeManifest(string $scriptUrl = self::LATEST): void
    {
        Http::fake([BrowserSignals::MANIFEST_URL => Http::response(['version' => '1.6.0', 'scriptUrl' => $scriptUrl])]);
    }

    private function service(): BrowserSignals
    {
        return $this->laravel()->make(BrowserSignals::class);
    }

    public function test_off_by_default_and_prints_nothing(): void
    {
        Http::fake();

        $this->assertFalse($this->service()->isEnabled());
        $this->assertSame('', trim(Blade::render('<x-opportify::browser-signals />')));
        $this->assertSame('', trim(Blade::render('@opportifyBrowserSignals')));
        Http::assertNothingSent();
    }

    public function test_enabled_without_a_valid_public_key_prints_nothing(): void
    {
        config(['opportify.browser_signals.enabled' => true, 'opportify.browser_signals.public_key' => 'sk_secret_key']);

        $this->assertFalse($this->service()->isEnabled());
        $this->assertSame('', (string) $this->service()->scriptTag());
    }

    public function test_component_prints_the_latest_script_with_interception_disabled(): void
    {
        $this->enable();
        $this->fakeManifest();

        $html = trim(Blade::render('<x-opportify::browser-signals />'));

        $this->assertSame(
            '<script src="'.self::LATEST.'" data-opportify-key="'.self::PUBLIC_KEY.'" data-opty-intercept="disabled" async></script>',
            $html,
        );
    }

    public function test_in_flight_email_validation_is_opt_in(): void
    {
        $this->enable();
        $this->fakeManifest();
        $this->assertStringNotContainsString('data-opty-email-validation', (string) $this->service()->scriptTag());

        config(['opportify.browser_signals.email_validation' => true]);
        $this->assertTrue($this->service()->isEmailValidationEnabled());
        $this->assertSame(
            '<script src="'.self::LATEST.'" data-opportify-key="'.self::PUBLIC_KEY.'" data-opty-intercept="disabled" async data-opty-email-validation></script>',
            trim(Blade::render('<x-opportify::browser-signals />')),
        );
    }

    public function test_in_flight_email_validation_needs_browser_signals(): void
    {
        config(['opportify.browser_signals.email_validation' => true, 'opportify.browser_signals.public_key' => self::PUBLIC_KEY]);

        $this->assertFalse($this->service()->isEmailValidationEnabled());
        $this->assertSame('', (string) $this->service()->scriptTag());
    }

    public function test_nonce_from_attribute_and_directive(): void
    {
        $this->enable();
        $this->fakeManifest();

        $this->assertStringContainsString(' nonce="abc&quot;123"', Blade::render('<x-opportify::browser-signals nonce=\'abc"123\' />'));
        $this->assertStringContainsString(' nonce="n-1"', Blade::render("@opportifyBrowserSignals('n-1')"));
    }

    public function test_vite_nonce_is_used_when_set(): void
    {
        $this->enable();
        $this->fakeManifest();
        $vite = new \Illuminate\Foundation\Vite();
        $vite->useCspNonce('vite-nonce');
        $this->laravel()->instance(\Illuminate\Foundation\Vite::class, $vite);

        $this->assertStringContainsString(' nonce="vite-nonce"', (string) $this->service()->scriptTag());
    }

    public function test_script_url_is_cached(): void
    {
        $this->enable();
        $this->fakeManifest();

        $this->service()->scriptUrl();
        $this->service()->scriptUrl();

        Http::assertSentCount(1);
        $this->assertSame(self::LATEST, Cache::get(BrowserSignals::CACHE_KEY));

        $this->service()->flush();
        $this->assertNull(Cache::get(BrowserSignals::CACHE_KEY));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function rejectedScriptUrls(): iterable
    {
        yield 'other host' => ['https://evil.example.com/f/v1.6.0.min.js'];
        yield 'look-alike host' => ['https://cdn.opportify.ai.evil.example/x.js'];
        yield 'http' => ['http://cdn.opportify.ai/f/v1.6.0.min.js'];
        yield 'user info' => ['https://user@cdn.opportify.ai/f/v1.6.0.min.js'];
        yield 'port' => ['https://cdn.opportify.ai:8443/f/v1.6.0.min.js'];
        yield 'quote' => ['https://cdn.opportify.ai/f/v1.6.0.min.js"onload="x'];
        yield 'relative' => ['/f/v1.6.0.min.js'];
    }

    #[DataProvider('rejectedScriptUrls')]
    public function test_manifest_urls_off_the_cdn_are_ignored(string $url): void
    {
        $this->enable();
        $this->fakeManifest($url);
        config(['opportify.browser_signals.script_version' => 'v1.5.2']);

        $this->assertFalse(BrowserSignals::isAllowedScriptUrl($url));
        $this->assertSame('https://cdn.opportify.ai/f/v1.5.2.min.js', $this->service()->scriptUrl());
    }

    public function test_unreachable_manifest_uses_the_fallback_and_caches_it_briefly(): void
    {
        $this->enable();
        Http::fake(fn () => throw new ConnectionException('timed out'));

        $this->assertSame(self::LATEST, $this->service()->scriptUrl());
        $this->assertSame(self::LATEST, Cache::get(BrowserSignals::CACHE_KEY));
    }

    public function test_manifest_error_status_uses_the_fallback(): void
    {
        $this->enable();
        Http::fake([BrowserSignals::MANIFEST_URL => Http::response('', 503)]);
        config(['opportify.browser_signals.script_version' => 'not-a-version']);

        $this->assertSame('https://cdn.opportify.ai/f/v'.BrowserSignals::DEFAULT_VERSION.'.min.js', $this->service()->scriptUrl());
    }

    private function serviceWithBrokenCache(bool $readWorks): BrowserSignals
    {
        $store = Mockery::mock(CacheRepository::class);
        if ($readWorks) {
            $store->shouldReceive('get')->andReturn(null);
        } else {
            $store->shouldReceive('get')->andThrow(new RuntimeException('Connection refused'));
        }
        $store->shouldReceive('put')->andThrow(new RuntimeException('Connection refused'));
        $store->shouldReceive('forget')->andThrow(new RuntimeException('Connection refused'));

        /** @var CacheFactory&MockInterface $cache */
        $cache = Mockery::mock(CacheFactory::class);
        $cache->shouldReceive('store')->andReturn($store);

        $app = $this->laravel();

        return new BrowserSignals($app->make('config'), $cache, $app->make(HttpFactory::class), $app);
    }

    public function test_unreachable_cache_falls_back_without_breaking_the_page(): void
    {
        $this->enable();
        Http::fake();
        config(['opportify.browser_signals.script_version' => '1.5.2']);
        $service = $this->serviceWithBrokenCache(readWorks: false);

        $this->assertSame('https://cdn.opportify.ai/f/v1.5.2.min.js', $service->scriptUrl());
        $this->assertStringContainsString('v1.5.2.min.js', (string) $service->scriptTag());
        Http::assertNothingSent();

        $service->flush();
    }

    public function test_cache_write_failure_still_returns_the_latest_script(): void
    {
        $this->enable();
        $this->fakeManifest();

        $this->assertSame(self::LATEST, $this->serviceWithBrokenCache(readWorks: true)->scriptUrl());
    }

    public function test_public_key_format(): void
    {
        $this->assertTrue(BrowserSignals::isValidPublicKey('pk_live_AbC-123_x'));
        $this->assertFalse(BrowserSignals::isValidPublicKey('pk_'));
        $this->assertFalse(BrowserSignals::isValidPublicKey('pk_a b'));
        $this->assertFalse(BrowserSignals::isValidPublicKey(''));
    }
}
