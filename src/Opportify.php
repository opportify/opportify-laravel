<?php

namespace Opportify\Laravel;

use Illuminate\Contracts\Container\Container;
use Opportify\Laravel\FraudProtection\FraudProtection;
use Opportify\Laravel\Insights\EmailInsights;
use Opportify\Laravel\Insights\IpInsights;

/**
 * Entry point behind the `Opportify` facade.
 */
class Opportify
{
    public function __construct(
        private readonly Container $container,
    ) {
    }

    /**
     * Fraud Protection: check submissions and read advisory risk scores.
     */
    public function fraud(): FraudProtection
    {
        return $this->container->make(FraudProtection::class);
    }

    /**
     * Email Insights: analyze one email address, or reach the SDK for batches.
     */
    public function email(): EmailInsights
    {
        return $this->container->make(EmailInsights::class);
    }

    /**
     * IP Insights: analyze one IP address, or reach the SDK for batches.
     */
    public function ip(): IpInsights
    {
        return $this->container->make(IpInsights::class);
    }
}
