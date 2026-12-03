<?php

namespace Opportify\Laravel\Insights;

use OpenAPI\Client\Api\EmailInsightsApi;
use Opportify\Laravel\Exceptions\ApiException;
use Opportify\Sdk\EmailInsights as SdkEmailInsights;

/**
 * Email Insights client. Reached through `Opportify::email()`.
 *
 * @see https://www.opportify.ai/docs/api-reference/analyze-email
 */
class EmailInsights extends InsightsClient
{
    protected const PRODUCT = 'Email Insights';

    protected const CACHE_PREFIX = 'opportify:email:';

    /**
     * Analyzes one email address. Results are cached for `opportify.cache.ttl`
     * seconds.
     *
     * @param  array<string, bool>  $options  `enableAi`, `enableAutoCorrection` and `enableDomainEnrichment` (the SDK turns all three on by default).
     * @return array<string, mixed> The decoded response, for example `isDeliverable`, `emailType` and `riskReport`.
     *
     * @throws ApiException when the key is missing or the call fails.
     */
    public function analyze(string $email, array $options = []): array
    {
        $email = trim($email);
        ksort($options);

        return $this->remember(
            ['email' => strtolower($email), 'options' => $options],
            fn (): object => $this->sdk(null)->analyze(['email' => $email] + $options),
        );
    }

    /**
     * The PHP SDK client, configured with your API key, for batch analysis
     * and exports. Calls made through it are not cached, and SDK exceptions
     * are not converted.
     *
     * @param  float|null  $timeout  Seconds; {@see InsightsClient::BATCH_TIMEOUT} by default.
     */
    public function sdk(?float $timeout = self::BATCH_TIMEOUT): SdkEmailInsights
    {
        return new SdkEmailInsights(
            $this->apiKey(),
            new EmailInsightsApi($this->guzzle($timeout), $this->sdkConfiguration()),
        );
    }
}
