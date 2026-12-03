<?php

namespace Opportify\Laravel\FraudProtection;

use Illuminate\Http\Request;
use Opportify\Laravel\Support\Text;

/**
 * Builds the reserved Request Context `formData` keys from the visitor's HTTP
 * request headers.
 *
 * @see https://www.opportify.ai/docs/fraud-protection/api-request-context
 */
final class RequestContext
{
    /** Longest `formData` value the API accepts. */
    public const MAX_VALUE_LENGTH = 512;

    /**
     * Reserved `formData` keys and the request header each one is read from.
     * The order is the order they are sent in.
     */
    public const HEADERS = [
        'user_agent' => 'User-Agent',
        'accept_language' => 'Accept-Language',
        'referer' => 'Referer',
        'sec_ch_ua' => 'Sec-CH-UA',
        'sec_ch_ua_platform' => 'Sec-CH-UA-Platform',
        'sec_ch_ua_mobile' => 'Sec-CH-UA-Mobile',
    ];

    /**
     * Reads the Request Context keys.
     *
     * @param  callable(string): mixed  $header  Returns the value of the named request header, or null when it is missing.
     * @return array<string, string> Only keys with a non-empty value.
     */
    public static function fromHeaders(callable $header): array
    {
        $context = [];

        foreach (self::HEADERS as $key => $name) {
            $value = $header($name);
            if (is_array($value)) {
                $value = reset($value);
            }
            if (! is_string($value)) {
                continue;
            }

            if ($key === 'referer') {
                $value = self::stripReferer($value);
            }

            $value = self::cleanValue($value);
            if ($value !== null) {
                $context[$key] = $value;
            }
        }

        return $context;
    }

    /**
     * Reads the Request Context keys from a Laravel request.
     *
     * @return array<string, string> Only keys with a non-empty value.
     */
    public static function fromRequest(Request $request): array
    {
        return self::fromHeaders(static fn (string $name): ?string => $request->headers->get($name));
    }

    /**
     * The `origin` hostname for a Laravel request: the browser's `Origin`
     * header, else the `app.url` setting, else the request host.
     */
    public static function originFromRequest(Request $request, ?string $appUrl): ?string
    {
        return self::originHost($request->headers->get('Origin'), $appUrl, $request->getHost());
    }

    /**
     * Reduces a referrer URL to its scheme, host (with port) and path. User
     * info, the query string and the fragment are removed because they can
     * carry tokens or personal data.
     */
    public static function stripReferer(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }

        $parts = parse_url($url);
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host']) || $parts['host'] === '') {
            return null;
        }

        $result = strtolower($parts['scheme']).'://'.$parts['host'];
        if (isset($parts['port'])) {
            $result .= ':'.$parts['port'];
        }

        return $result.($parts['path'] ?? '');
    }

    /**
     * The hostname to send as `origin`: the page the browser script ran on.
     *
     * The browser's `Origin` header is used when it is an http or https URL,
     * because the token was issued for that page. Otherwise the first
     * fallback that yields a hostname is used, such as the current site's
     * base URL and then the request's host name. The result has no scheme,
     * port or path.
     */
    public static function originHost(?string $originHeader, ?string ...$fallbacks): ?string
    {
        $originHeader = trim((string) $originHeader);
        if ($originHeader !== '') {
            $parts = parse_url($originHeader);
            $scheme = is_array($parts) ? strtolower($parts['scheme'] ?? '') : '';
            if (($scheme === 'http' || $scheme === 'https') && isset($parts['host'])) {
                $host = CheckRequest::normalizeOrigin($parts['host']);
                if ($host !== null) {
                    return $host;
                }
            }
        }

        foreach ($fallbacks as $fallback) {
            $fallback = trim((string) $fallback);
            if ($fallback === '' || str_starts_with($fallback, '/')) {
                // Relative URLs such as `/` have no host.
                continue;
            }

            $host = CheckRequest::normalizeOrigin($fallback);
            if ($host !== null) {
                return $host;
            }
        }

        return null;
    }

    /**
     * Trims a value and shortens it to {@see MAX_VALUE_LENGTH}, or returns
     * null when it is empty.
     */
    public static function cleanValue(?string $value): ?string
    {
        // Header values cannot contain line breaks; drop any other control characters.
        $value = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', '', (string) $value));
        if ($value === '') {
            return null;
        }

        $value = trim(Text::limitUtf16($value, self::MAX_VALUE_LENGTH));

        return $value === '' ? null : $value;
    }
}
