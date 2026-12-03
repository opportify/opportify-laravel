<?php

namespace Opportify\Laravel\Tests\Feature;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Cache;
use Opportify\Laravel\Exceptions\ApiException;
use Opportify\Laravel\Facades\Opportify;
use Opportify\Laravel\Insights\EmailInsights;
use Opportify\Laravel\Insights\InsightsClient;
use Opportify\Laravel\Insights\IpInsights;
use Opportify\Laravel\Tests\TestCase;
use Opportify\Sdk\EmailInsights as SdkEmailInsights;
use Opportify\Sdk\IpInsights as SdkIpInsights;
use Psr\Http\Message\RequestInterface;

final class InsightsTest extends TestCase
{
    /** @var array<mixed>|\ArrayAccess<int, mixed> Guzzle history entries: ['request' => RequestInterface, 'options' => array]. */
    private array|\ArrayAccess $history = [];

    /** @var list<array<string, mixed>> */
    private array $clientOptions = [];

    /**
     * @template T of InsightsClient
     *
     * @param  class-string<T>  $class
     * @param  list<Response|\Throwable>  $responses
     * @return T
     */
    private function client(string $class, array $responses): InsightsClient
    {
        $this->history = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        $client = new $class(
            $this->laravel()->make('config'),
            $this->laravel()->make('cache'),
            function (array $options) use ($stack): GuzzleClient {
                $this->clientOptions[] = $options;

                return new GuzzleClient($options + ['handler' => $stack]);
            },
        );
        $this->laravel()->instance($class, $client);

        return $client;
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private static function jsonResponse(array $body, int $status = 200): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], (string) json_encode($body));
    }

    public function test_email_analyze_calls_the_sdk_with_the_key_and_timeout(): void
    {
        config(['opportify.timeout' => 4]);
        $this->client(EmailInsights::class, [self::jsonResponse([
            'emailAddress' => 'jane@example.com',
            'isDeliverable' => 'yes',
            'emailType' => 'free',
            'riskReport' => ['score' => 250, 'level' => 'lowest'],
        ])]);

        $result = Opportify::email()->analyze(' jane@example.com ', ['enableAi' => false]);

        $this->assertSame('yes', $result['isDeliverable']);
        $this->assertSame('lowest', $result['riskReport']['level']);

        $entry = $this->history[0] ?? null;
        $this->assertIsArray($entry);
        $request = $entry['request'];
        $this->assertInstanceOf(RequestInterface::class, $request);
        $this->assertSame('https://api.opportify.ai/insights/v1/email/analyze', (string) $request->getUri());
        $this->assertSame(self::API_KEY, $request->getHeaderLine('x-opportify-token'));
        $this->assertStringStartsWith('opportify-laravel/', $request->getHeaderLine('User-Agent'));
        $body = json_decode((string) $request->getBody(), true);
        $this->assertIsArray($body);
        $this->assertSame('jane@example.com', $body['email']);
        $this->assertFalse($body['enableAI']);
        $this->assertSame(4.0, $this->clientOptions[0]['timeout']);
        $this->assertSame(2.0, $this->clientOptions[0]['connect_timeout']);
    }

    public function test_results_are_cached_under_a_hashed_key(): void
    {
        $this->client(EmailInsights::class, [self::jsonResponse(['emailAddress' => 'jane@example.com', 'isDeliverable' => 'yes'])]);

        Opportify::email()->analyze('jane@example.com');
        $again = Opportify::email()->analyze('JANE@example.com');

        $this->assertSame('yes', $again['isDeliverable']);
        $this->assertCount(1, (array) $this->history, 'The second call is answered from the cache.');

        $store = Cache::store()->getStore();
        $this->assertInstanceOf(\Illuminate\Cache\ArrayStore::class, $store);
        $keys = array_keys((array) (new \ReflectionProperty($store, 'storage'))->getValue($store));
        $this->assertCount(1, $keys);
        $this->assertStringStartsWith('opportify:email:', $keys[0]);
        $this->assertStringNotContainsString('jane', $keys[0]);
    }

    public function test_cache_can_be_turned_off(): void
    {
        config(['opportify.cache.ttl' => 0]);
        $this->client(IpInsights::class, [
            self::jsonResponse(['ipAddress' => '203.0.113.10', 'connectionType' => 'residential']),
            self::jsonResponse(['ipAddress' => '203.0.113.10', 'connectionType' => 'residential']),
        ]);

        Opportify::ip()->analyze('203.0.113.10');
        $result = Opportify::ip()->analyze('203.0.113.10');

        $this->assertSame('residential', $result['connectionType']);
        $this->assertCount(2, (array) $this->history);
        $entry = $this->history[0] ?? null;
        $this->assertIsArray($entry);
        $this->assertInstanceOf(RequestInterface::class, $entry['request']);
        $this->assertSame('https://api.opportify.ai/insights/v1/ip/analyze', (string) $entry['request']->getUri());
    }

    public function test_cache_uses_the_configured_store(): void
    {
        config(['opportify.cache.store' => 'file']);
        Cache::store('file')->flush();
        $this->client(IpInsights::class, [self::jsonResponse(['ipAddress' => '203.0.113.10'])]);

        Opportify::ip()->analyze('203.0.113.10');

        $this->assertSame(['ipAddress' => '203.0.113.10'], Opportify::ip()->analyze('203.0.113.10'));
        $this->assertCount(1, (array) $this->history);
        Cache::store('file')->flush();
    }

    public function test_http_errors_are_mapped_without_personal_data(): void
    {
        $this->client(EmailInsights::class, [self::jsonResponse(['errorCode' => 'INVALID_TOKEN', 'errorMessage' => 'jane@example.com is bad'], 403)]);

        try {
            Opportify::email()->analyze('jane@example.com');
            $this->fail('Expected ApiException');
        } catch (ApiException $e) {
            $this->assertSame(403, $e->statusCode);
            $this->assertSame('INVALID_TOKEN', $e->errorCode);
            $this->assertStringStartsWith('Email Insights API error: the API key was rejected', $e->getMessage());
            $this->assertStringNotContainsString('jane', $e->getMessage());
        }
    }

    public function test_connection_errors_are_transport_errors(): void
    {
        $this->client(IpInsights::class, [new ConnectException('timed out', new Request('POST', 'https://api.opportify.ai'))]);

        try {
            Opportify::ip()->analyze('203.0.113.10');
            $this->fail('Expected ApiException');
        } catch (ApiException $e) {
            $this->assertSame('transport', $e->reasonCode());
            $this->assertStringStartsWith('IP Insights API could not be reached', $e->getMessage());
        }
    }

    public function test_missing_api_key_throws_before_any_call(): void
    {
        config(['opportify.api_key' => null]);
        $this->client(EmailInsights::class, []);

        try {
            Opportify::email()->analyze('jane@example.com');
            $this->fail('Expected ApiException');
        } catch (ApiException $e) {
            $this->assertSame('no_api_key', $e->reasonCode());
            $this->assertSame([], (array) $this->history);
        }
    }

    public function test_sdk_clients_are_configured_for_batches(): void
    {
        $this->assertInstanceOf(SdkEmailInsights::class, $this->client(EmailInsights::class, [])->sdk());
        $this->assertInstanceOf(SdkIpInsights::class, $this->client(IpInsights::class, [])->sdk());
        $this->assertSame(InsightsClient::BATCH_TIMEOUT, $this->clientOptions[0]['timeout']);
    }

    public function test_default_guzzle_client_is_used_without_a_factory(): void
    {
        $client = new EmailInsights($this->laravel()->make('config'), $this->laravel()->make('cache'));

        $this->assertInstanceOf(SdkEmailInsights::class, $client->sdk());
        $this->assertInstanceOf(EmailInsights::class, Opportify::email());
        $this->assertInstanceOf(IpInsights::class, Opportify::ip());
    }
}
