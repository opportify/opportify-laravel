<?php

namespace Opportify\Laravel\FraudProtection;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use JsonException;
use Opportify\Laravel\Exceptions\ApiException;

/**
 * Minimal client for the Fraud Protection analyze endpoint.
 *
 * It uses Laravel's HTTP client, so `Http::fake()` in your tests and
 * Telescope's HTTP client watcher see every call.
 *
 * @see https://www.opportify.ai/docs/api-reference/fraud-intel/analyze-fraud
 */
class FraudProtectionClient
{
    public const ENDPOINT = 'https://api.opportify.ai/intel/v1/fraud/analyze';

    /** Seconds allowed to open the connection. */
    public const CONNECT_TIMEOUT = 2.0;

    public function __construct(
        private readonly HttpFactory $http,
        #[\SensitiveParameter]
        private readonly string $apiKey,
        private readonly float $timeout = 3.0,
        private readonly string $userAgent = 'opportify-laravel',
        private readonly string $endpoint = self::ENDPOINT,
    ) {
    }

    /**
     * Sends one submission for analysis.
     *
     * @param  array<string, mixed>  $payload  Body built by {@see CheckRequest::toPayload()}, or your own.
     *
     * @throws ApiException when the call fails or the response cannot be read.
     */
    public function analyze(array $payload): AnalysisResult
    {
        try {
            $response = $this->http
                ->withHeaders([
                    'Accept' => 'application/json',
                    'x-opportify-token' => $this->apiKey,
                ])
                ->withUserAgent($this->userAgent)
                ->timeout($this->timeout)
                ->connectTimeout(min(self::CONNECT_TIMEOUT, $this->timeout))
                ->withoutRedirecting()
                ->asJson()
                ->post($this->endpoint, $payload);
        } catch (ConnectionException $e) {
            throw ApiException::transport($e);
        }

        $status = $response->status();
        $data = self::decode($response->body());

        if ($status < 200 || $status >= 300) {
            throw ApiException::fromStatus($status, is_array($data) ? ApiException::safeErrorCode($data['errorCode'] ?? null) : null);
        }

        if ($data === null) {
            throw ApiException::invalidResponse();
        }

        return AnalysisResult::fromArray($data);
    }

    /**
     * @return array<mixed>|null
     */
    private static function decode(string $body): ?array
    {
        if ($body === '') {
            return null;
        }

        try {
            $data = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        return is_array($data) ? $data : null;
    }
}
