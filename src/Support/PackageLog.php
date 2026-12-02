<?php

namespace Opportify\Laravel\Support;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Log\LogManager;
use Psr\Log\LoggerInterface;

/**
 * Resolves the log channel set in `opportify.log.channel`.
 */
final class PackageLog
{
    /**
     * The configured channel, or null when logging is turned off.
     */
    public static function channel(Config $config, LogManager $log): ?LoggerInterface
    {
        if (! $config->get('opportify.log.enabled', true)) {
            return null;
        }

        $channel = $config->get('opportify.log.channel');

        return $log->channel(is_string($channel) && $channel !== '' ? $channel : null);
    }
}
