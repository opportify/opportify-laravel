<?php

namespace Opportify\Laravel\Insights;

use OpenAPI\Client\Api\IPInsightsApi;
use Opportify\Laravel\Exceptions\ApiException;
use Opportify\Sdk\IpInsights as SdkIpInsights;

/**
 * IP Insights client. Reached through `Opportify::ip()`.
 *
 * @see https://www.opportify.ai/docs/api-reference/analyze-ip
 */
class IpInsights extends InsightsClient
{
    protected const PRODUCT = 'IP Insights';

    protected const CACHE_PREFIX = 'opportify:ip:';

    /**
     * Analyzes one IPv4 or IPv6 address. Results are cached for
     * `opportify.cache.ttl` seconds.
     *
     * @param  array<string, bool>  $options  `enableAi`.
     * @return array<string, mixed> The decoded response, for example `connectionType`, `geo`, `blocklisted` and `riskReport`.
     *
     * @throws ApiException when the key is missing or the call fails.
     */
    public function analyze(string $ip, array $options = []): array
    {
        $ip = trim($ip);
        ksort($options);

        return $this->remember(
            ['ip' => strtolower($ip), 'options' => $options],
            fn (): object => $this->sdk(null)->analyze(['ip' => $ip] + $options),
        );
    }

    /**
     * The PHP SDK client, configured with your API key, for batch analysis
     * and exports. Calls made through it are not cached, and SDK exceptions
     * are not converted.
     *
     * @param  float|null  $timeout  Seconds; {@see InsightsClient::BATCH_TIMEOUT} by default.
     */
    public function sdk(?float $timeout = self::BATCH_TIMEOUT): SdkIpInsights
    {
        return new SdkIpInsights(
            $this->apiKey(),
            new IPInsightsApi($this->guzzle($timeout), $this->sdkConfiguration()),
        );
    }
}
