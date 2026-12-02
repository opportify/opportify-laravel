<?php

namespace Opportify\Laravel\Support;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Translation\Translator;
use Opportify\Laravel\FraudProtection\Guidance;

/**
 * Resolves visitor messages: a non-empty `opportify.messages.<key>` setting
 * first, then the package translation (`opportify::opportify.<key>`).
 *
 * The `fraud.blocked_message` setting is kept as an override of the generic
 * message. Placeholders may be written as `:suggestion` or `{suggestion}`.
 */
final class Messages
{
    /**
     * @param  array<string, string>  $replace
     */
    public static function text(Config $config, Translator $translator, string $key, array $replace = []): string
    {
        $text = $config->get('opportify.messages.'.$key);
        if ((! is_string($text) || trim($text) === '') && $key === Guidance::GENERIC) {
            $text = $config->get('opportify.fraud.blocked_message');
        }

        if (! is_string($text) || trim($text) === '') {
            $translated = $translator->get('opportify::opportify.'.$key, $replace);
            $text = is_string($translated) ? $translated : '';
        }

        foreach ($replace as $name => $value) {
            $text = str_replace([':'.$name, '{'.$name.'}'], $value, $text);
        }

        return $text;
    }
}
