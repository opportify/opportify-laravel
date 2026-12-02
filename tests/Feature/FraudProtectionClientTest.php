<?php

namespace Opportify\Laravel\Tests\Feature;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Opportify\Laravel\Exceptions\ApiException;
use Opportify\Laravel\FraudProtection\FraudProtectionClient;
use Opportify\Laravel\FraudProtection\RiskLevel;
use Opportify\Laravel\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class FraudProtectionClientTest extends TestCase
{
    private function client(float $timeout = 3.0): FraudProtectionClient
    {
        return new FraudProtectionClient($this->laravel()->make(\Illuminate\Http\Client\Factory::class), self::API_KEY, $timeout, 'test-agent');
    }

    public function test_posts_json_with_api_key_header(): void
    {
        Http::fake([FraudProtectionClient::ENDPOINT => Http::response([
            'score' => 870,
            'level' => 'high',
            'factors' => ['email:disposable-domain', 'ip:vpn'],
            'sources' => ['email' => ['isDeliverable' => 'no']],
        ])]);

        $result = $this->client(4.0)->analyze(['email' => 'jane@example.com', 'submissionType' => 'registration']);

        $this->assertSame(870, $result->score);
        $this->assertSame(RiskLevel::High, $result->level);
        $this->assertSame(['email:disposable-domain', 'ip:vpn'], $result->factors);
        $this->assertSame('no', $result->raw['sources']['email']['isDeliverable']);
        $this->assertSame(['Email uses a disposable address provider', 'IP address belongs to a VPN'], $result->describeFactors());

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            return $request->method() === 'POST'
                && $request->url() === FraudProtectionClient::ENDPOINT
                && $request->header('x-opportify-token') === [self::API_KEY]
                && $request->header('User-Agent') === ['test-agent']
                && $request->isJson()
                && $request->data() === ['email' => 'jane@example.com', 'submissionType' => 'registration'];
        });
    }

    /**
     * @return iterable<string, array{int, string, string, string|null}>
     */
    public static function errorResponses(): iterable
    {
        yield 'bad request' => [400, '{"errorCode":"INVALID_REQUEST","errorMessage":"email is invalid"}', 'http_400', 'INVALID_REQUEST'];
        yield 'invalid key' => [403, '{"errorCode":"INVALID_TOKEN"}', 'http_403', 'INVALID_TOKEN'];
        yield 'quota' => [402, '{"errorCode":"QUOTA_EXCEEDED"}', 'http_402', 'QUOTA_EXCEEDED'];
        yield 'rate limit' => [429, '{"errorCode":"TOO_MANY_REQUESTS"}', 'http_429', 'TOO_MANY_REQUESTS'];
        yield 'server error without body' => [500, '', 'http_500', null];
        yield 'gateway html' => [502, '<html>Bad gateway</html>', 'http_502', null];
        yield 'unsafe error code is sanitised' => [400, '{"errorCode":"BAD\nCODE <x>"}', 'http_400', 'BADCODEx'];
        yield 'unexpected status' => [418, '{}', 'http_418', null];
    }

    #[DataProvider('errorResponses')]
    public function test_error_statuses_throw_api_exception(int $status, string $body, string $reason, ?string $errorCode): void
    {
        Http::fake([FraudProtectionClient::ENDPOINT => Http::response($body, $status)]);

        try {
            $this->client()->analyze(['email' => 'jane@example.com', 'submissionType' => 'registration']);
            $this->fail('Expected ApiException');
        } catch (ApiException $e) {
            $this->assertSame($status, $e->statusCode);
            $this->assertSame($errorCode, $e->errorCode);
            $this->assertSame($reason, $e->reasonCode());
            $this->assertStringNotContainsString('jane@example.com', $e->getMessage());
            $this->assertStringNotContainsString(self::API_KEY, $e->getMessage());
            $this->assertStringNotContainsString('email is invalid', $e->getMessage(), 'API messages are not copied into logs.');
        }
    }

    public function test_connection_failure_throws_transport_exception(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out'));

        try {
            $this->client()->analyze(['email' => 'jane@example.com']);
            $this->fail('Expected ApiException');
        } catch (ApiException $e) {
            $this->assertNull($e->statusCode);
            $this->assertSame('transport', $e->reasonCode());
            $this->assertSame('Fraud Protection API could not be reached (ConnectionException).', $e->getMessage());
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unreadableBodies(): iterable
    {
        yield 'empty' => [''];
        yield 'not json' => ['ok'];
        yield 'json scalar' => ['"ok"'];
        yield 'missing level' => ['{"score":500}'];
        yield 'unknown level' => ['{"score":500,"level":"extreme"}'];
        yield 'non-numeric score' => ['{"score":"high","level":"high"}'];
    }

    #[DataProvider('unreadableBodies')]
    public function test_unreadable_success_body_throws_invalid_response(string $body): void
    {
        Http::fake([FraudProtectionClient::ENDPOINT => Http::response($body, 200)]);

        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('could not read');

        $this->client()->analyze(['email' => 'jane@example.com']);
    }

    public function test_factor_codes_are_sanitised(): void
    {
        Http::fake([FraudProtectionClient::ENDPOINT => Http::response([
            'score' => 600,
            'level' => 'medium',
            'factors' => ['email:free-provider', "bad\ncode", 42, ''],
        ])]);

        $this->assertSame(['email:free-provider', 'badcode'], $this->client()->analyze(['userIp' => '203.0.113.10'])->factors);
    }
}
