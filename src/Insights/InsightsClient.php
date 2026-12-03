<?php

namespace Opportify\Laravel\Insights;

use Closure;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\ClientInterface;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Config\Repository as Config;
use OpenAPI\Client\ApiException as SdkApiException;
use OpenAPI\Client\Configuration as SdkConfiguration;
use Opportify\Laravel\Exceptions\ApiException;
use Opportify\Laravel\OpportifyServiceProvider;

/**
 * Shared plumbing for the Email Insights and IP Insights clients, which wrap
 * the Opportify PHP SDK (`opportify/opportify-sdk-php`).
 *
 * The package builds the SDK's HTTP client itself, so the configured timeout
 * applies, and caches results for a short time. Like the Fraud Protection
 * service, it holds no request state and reads the configuration on every
 * call (safe under Laravel Octane).
 */
abstract class InsightsClient
{
    public const HOST = 'https://api.opportify.ai/insights/v1';

    /** Seconds allowed for batch and export calls made through {@see sdk()}. */
    public const BATCH_TIMEOUT = 30.0;

    /** Product name used in error messages. */
    protected const PRODUCT = 'Opportify';

    /** Cache key prefix. */
    protected const CACHE_PREFIX = 'opportify:';

    /**
     * @param  (Closure(array<string, mixed>): ClientInterface)|null  $guzzleFactory  Builds the Guzzle client from its options. Tests pass a client with a mock handler.
     */
    public function __construct(
        protected readonly Config $config,
        protected readonly CacheFactory $cache,
        protected readonly ?Closure $guzzleFactory = null,
    ) {
    }

    /**
     * Calls the SDK, or returns the cached result for the same input.
     *
     * @param  array<string, mixed>  $cacheInput
     * @param  Closure(): object  $call
     * @return array<string, mixed>
     *
     * @throws ApiException
     */
    protected function remember(array $cacheInput, Closure $call): array
    {
        $ttl = $this->config->get('opportify.cache.ttl', 600);
        $ttl = is_numeric($ttl) ? (int) $ttl : 0;

        if ($ttl <= 0) {
            return $this->call($call);
        }

        // The key is a hash, so no email or IP address is stored in it.
        $key = static::CACHE_PREFIX.hash('sha256', (string) json_encode($cacheInput));
        $store = $this->config->get('opportify.cache.store');
        $repository = $this->cache->store(is_string($store) && $store !== '' ? $store : null);

        $cached = $repository->get($key);
        if (is_array($cached)) {
            /** @var array<string, mixed> $cached */
            return $cached;
        }

        $result = $this->call($call);
        $repository->put($key, $result, $ttl);

        return $result;
    }

    /**
     * @param  Closure(): object  $call
     * @return array<string, mixed>
     *
     * @throws ApiException
     */
    protected function call(Closure $call): array
    {
        if ($this->apiKey() === '') {
            throw ApiException::missingApiKey(static::PRODUCT);
        }

        try {
            $result = $call();
        } catch (SdkApiException $e) {
            throw $this->mapException($e);
        }

        $data = json_decode((string) json_encode($result), true);
        if (! is_array($data)) {
            throw ApiException::invalidResponse(static::PRODUCT);
        }

        /** @var array<string, mixed> $data */
        return $data;
    }

    /**
     * The SDK configuration: API key and host, kept per client rather than
     * in the SDK's shared default configuration.
     */
    protected function sdkConfiguration(): SdkConfiguration
    {
        return (new SdkConfiguration())
            ->setHost(self::HOST)
            ->setApiKey('x-opportify-token', $this->apiKey())
            ->setUserAgent('opportify-laravel/'.OpportifyServiceProvider::version());
    }

    /**
     * The Guzzle client the SDK sends requests with.
     */
    protected function guzzle(?float $timeout = null): ClientInterface
    {
        $timeout ??= $this->timeout();
        $options = [
            'timeout' => $timeout,
            'connect_timeout' => min(2.0, $timeout),
            'allow_redirects' => false,
        ];

        return $this->guzzleFactory !== null ? ($this->guzzleFactory)($options) : new GuzzleClient($options);
    }

    protected function apiKey(): string
    {
        $key = $this->config->get('opportify.api_key');

        return is_string($key) ? trim($key) : '';
    }

    protected function timeout(): float
    {
        $timeout = $this->config->get('opportify.timeout', 3);

        return is_numeric($timeout) ? max(0.5, min(30.0, (float) $timeout)) : 3.0;
    }

    private function mapException(SdkApiException $e): ApiException
    {
        $status = $e->getCode();
        if ($status < 100) {
            return ApiException::transport($e, static::PRODUCT);
        }

        $body = $e->getResponseBody();
        $data = is_string($body) ? json_decode($body, true) : null;
        $errorCode = is_array($data) ? ApiException::safeErrorCode($data['errorCode'] ?? null) : null;

        return ApiException::fromStatus($status, $errorCode, static::PRODUCT);
    }
}
