<?php

namespace Opportify\Laravel\Tests\Unit;

use Opportify\Laravel\FraudProtection\RequestContext;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RequestContextTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $headers
     * @return callable(string): mixed
     */
    private static function headers(array $headers): callable
    {
        $lower = array_change_key_case($headers);

        return static fn (string $name): mixed => $lower[strtolower($name)] ?? null;
    }

    public function test_reads_the_six_reserved_keys_from_the_visitor_headers(): void
    {
        $context = RequestContext::fromHeaders(self::headers([
            'User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) Chrome/142.0.0.0 Safari/537.36',
            'Accept-Language' => 'pt-BR,pt;q=0.9,en;q=0.8',
            'Referer' => 'https://www.example.com/signup?email=jane%40example.com#step-2',
            'Sec-CH-UA' => '"Chromium";v="142", "Google Chrome";v="142"',
            'Sec-CH-UA-Platform' => '"macOS"',
            'Sec-CH-UA-Mobile' => '?0',
            'Cookie' => 'session=secret',
        ]));

        $this->assertSame([
            'user_agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) Chrome/142.0.0.0 Safari/537.36',
            'accept_language' => 'pt-BR,pt;q=0.9,en;q=0.8',
            'referer' => 'https://www.example.com/signup',
            'sec_ch_ua' => '"Chromium";v="142", "Google Chrome";v="142"',
            'sec_ch_ua_platform' => '"macOS"',
            'sec_ch_ua_mobile' => '?0',
        ], $context);
    }

    public function test_missing_and_empty_headers_are_left_out(): void
    {
        $context = RequestContext::fromHeaders(self::headers([
            'User-Agent' => 'Mozilla/5.0 Firefox/140.0',
            'Accept-Language' => '   ',
            'Referer' => '',
            'Sec-CH-UA' => null,
        ]));

        $this->assertSame(['user_agent' => 'Mozilla/5.0 Firefox/140.0'], $context);
        $this->assertSame([], RequestContext::fromHeaders(self::headers([])));
    }

    public function test_uses_the_first_value_of_a_repeated_header(): void
    {
        $context = RequestContext::fromHeaders(self::headers(['User-Agent' => ['first', 'second']]));

        $this->assertSame(['user_agent' => 'first'], $context);
    }

    public function test_values_are_truncated_to_512_characters(): void
    {
        $context = RequestContext::fromHeaders(self::headers([
            'User-Agent' => str_repeat('a', 600),
        ]));

        $this->assertSame(512, strlen($context['user_agent']));
    }

    public function test_truncation_counts_characters_outside_the_bmp_as_two(): void
    {
        $value = RequestContext::cleanValue(str_repeat('a', 511).'😀b');

        $this->assertSame(str_repeat('a', 511), $value);
    }

    public function test_invalid_utf8_is_converted_instead_of_dropped(): void
    {
        $value = RequestContext::cleanValue("caf\xE9");

        $this->assertSame('café', $value);
    }

    public function test_strip_referer_keeps_scheme_host_and_path(): void
    {
        $this->assertSame('https://www.example.com/signup', RequestContext::stripReferer('https://www.example.com/signup?token=abc#top'));
        $this->assertSame('https://example.com', RequestContext::stripReferer('https://example.com?x=1'));
        $this->assertSame('http://example.com:8080/a/b', RequestContext::stripReferer('HTTP://example.com:8080/a/b'));
        $this->assertSame('https://example.com/login', RequestContext::stripReferer('https://user:pass@example.com/login'));
    }

    public function test_strip_referer_drops_values_that_are_not_absolute_urls(): void
    {
        $this->assertNull(RequestContext::stripReferer(null));
        $this->assertNull(RequestContext::stripReferer(''));
        $this->assertNull(RequestContext::stripReferer('/relative/path'));
        $this->assertNull(RequestContext::stripReferer('not a url'));
        $this->assertNull(RequestContext::stripReferer('https://'));
    }

    public function test_referer_without_a_host_is_left_out(): void
    {
        $context = RequestContext::fromHeaders(self::headers(['Referer' => '/signup?x=1']));

        $this->assertArrayNotHasKey('referer', $context);
    }

    public function test_origin_host_uses_the_browser_origin_header(): void
    {
        $this->assertSame('shop.example.com', RequestContext::originHost('https://Shop.Example.com', 'https://www.example.com/', 'internal.local'));
        $this->assertSame('shop.example.com', RequestContext::originHost('http://shop.example.com:8443', 'https://www.example.com/'));
        $this->assertSame('::1', RequestContext::originHost('http://[::1]:8080'));
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function unusableOriginHeaders(): iterable
    {
        yield 'missing' => [null];
        yield 'empty' => [''];
        yield 'opaque origin' => ['null'];
        yield 'not http' => ['file:///tmp/form.html'];
        yield 'extension scheme' => ['chrome-extension://abcdef'];
        yield 'no host' => ['https://'];
    }

    #[DataProvider('unusableOriginHeaders')]
    public function test_origin_host_falls_back_to_the_site_base_url(?string $header): void
    {
        $this->assertSame('www.example.com', RequestContext::originHost($header, 'https://www.example.com/en/', 'internal.local'));
    }

    public function test_origin_host_falls_back_to_the_request_host_name(): void
    {
        $this->assertSame('example.com', RequestContext::originHost(null, '/', 'Example.com'));
        $this->assertSame('example.com', RequestContext::originHost(null, null, 'example.com:8080'));
        $this->assertSame('example.com', RequestContext::originHost('null', '', 'example.com'));
        $this->assertNull(RequestContext::originHost(null, '/', null));
    }
}
