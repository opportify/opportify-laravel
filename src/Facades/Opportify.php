<?php

namespace Opportify\Laravel\Facades;

use Illuminate\Support\Facades\Facade;
use Opportify\Laravel\FraudProtection\FraudProtection;
use Opportify\Laravel\Insights\EmailInsights;
use Opportify\Laravel\Insights\IpInsights;

/**
 * @method static FraudProtection fraud()
 * @method static EmailInsights email()
 * @method static IpInsights ip()
 *
 * @see \Opportify\Laravel\Opportify
 */
class Opportify extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Opportify\Laravel\Opportify::class;
    }
}
