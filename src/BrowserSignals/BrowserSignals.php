<?php

namespace Opportify\Laravel\BrowserSignals;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Log\LogManager;
use Illuminate\Support\HtmlString;
use Opportify\Laravel\Support\PackageLog;
use Throwable;

/**
 * Prints the Opportify browser script for Full Signal: the Fraud Protection
 * API and the browser script together, so one risk score uses behavioral
 * signals as well.
 *
 * Off by default. The tag is printed only when
 * `opportify.browser_signals.enabled` is true and a public key (`pk_...`) is
 * set. Submit interception is always disabled (`data-opty-intercept="disabled"`),
 * so the script never submits a form itself: it collects signals and adds
 * the hidden `opportifyToken` and `opportifyFormUUID` inputs that the
 * middleware and the `opportify_fraud` rule forward to the API.
 *
 * @see https://www.opportify.ai/docs/fraud-protection/js-script/overview
 */
class BrowserSignals
{
    /** Publishes the URL of the latest script version. */
    public const MANIFEST_URL = 'https://cdn.opportify.ai/f/latest.json';

    /** The only host a script URL may come from. */
    public const SCRIPT_HOST = 'cdn.opportify.ai';

    public const CACHE_KEY = 'opportify:browser-signals:script-url';

    /** Seconds the resolved URL is cached. */
    public const CACHE_TTL = 7200;

    /** Seconds the fallback URL is cached after the manifest could not be read. */
    public const FALLBACK_TTL = 300;

    /** Script version used when the configured one is not a valid version number. */
    public const DEFAULT_VERSION = '1.6.0';

    public function __construct(
        private readonly Config $config,
        private readonly CacheFactory $cache,
        private readonly HttpFactory $http,
        private readonly Container $container,
    ) {
    }

    /**
     * Whether the script should be printed: turned on and a valid public key set.
     */
    public function isEnabled(): bool
    {
        return (bool) $this->config->get('opportify.browser_signals.enabled', false)
            && self::isValidPublicKey($this->publicKey());
    }

    /**
     * Whether in-flight email validation is on. It needs Browser Signals:
     * the setting does nothing while the script is not printed.
     *
     * Each check uses Email Insights credits, and the typed address is sent
     * to Opportify before the form is submitted.
     *
     * @see https://www.opportify.ai/docs/fraud-protection/js-script/email-validation
     */
    public function isEmailValidationEnabled(): bool
    {
        return $this->isEnabled() && (bool) $this->config->get('opportify.browser_signals.email_validation', false);
    }

    public function publicKey(): string
    {
        $key = $this->config->get('opportify.browser_signals.public_key');

        return is_string($key) ? trim($key) : '';
    }

    /**
     * Whether a value has the format of an Opportify public key.
     */
    public static function isValidPublicKey(string $key): bool
    {
        return preg_match('/^pk_[A-Za-z0-9_-]+$/', $key) === 1;
    }

    /**
     * The `<script>` tag, or an empty string when Browser Signals is off.
     *
     * @param  string|null  $nonce  CSP nonce; when null, Laravel's Vite nonce is used if the app set one.
     */
    public function scriptTag(?string $nonce = null): HtmlString
    {
        if (! $this->isEnabled()) {
            return new HtmlString('');
        }

        $nonce ??= $this->viteNonce();
        $attributes = sprintf(
            'src="%s" data-opportify-key="%s" data-opty-intercept="disabled" async',
            e($this->scriptUrl()),
            e($this->publicKey()),
        );
        if ($this->isEmailValidationEnabled()) {
            $attributes .= ' data-opty-email-validation';
        }
        if ($nonce !== null && $nonce !== '') {
            $attributes .= sprintf(' nonce="%s"', e($nonce));
        }

        return new HtmlString('<script '.$attributes.'></script>');
    }

    /**
     * The script URL: the latest version from the CDN manifest, cached for
     * two hours, or the configured version when the manifest cannot be read.
     *
     * Fails open: if the cache store cannot be reached, the configured
     * version is used, so a cache outage never breaks the page.
     */
    public function scriptUrl(): string
    {
        try {
            $cache = $this->cache->store();
            $cached = $cache->get(self::CACHE_KEY);
        } catch (Throwable $e) {
            $this->warnCacheFailure($e);

            return $this->fallbackUrl();
        }

        if (is_string($cached) && self::isAllowedScriptUrl($cached)) {
            return $cached;
        }

        $url = $this->fetchManifestUrl();
        // Cache the fallback briefly, so an unreachable CDN is not asked on every page view.
        $resolved = $url ?? $this->fallbackUrl();

        try {
            $cache->put(self::CACHE_KEY, $resolved, $url !== null ? self::CACHE_TTL : self::FALLBACK_TTL);
        } catch (Throwable $e) {
            $this->warnCacheFailure($e);
        }

        return $resolved;
    }

    /**
     * Forgets the cached script URL. Does nothing if the cache store cannot be reached.
     */
    public function flush(): void
    {
        try {
            $this->cache->store()->forget(self::CACHE_KEY);
        } catch (Throwable $e) {
            $this->warnCacheFailure($e);
        }
    }

    /**
     * The URL built from `opportify.browser_signals.script_version`.
     */
    public function fallbackUrl(): string
    {
        $version = ltrim(trim((string) $this->config->get('opportify.browser_signals.script_version', '')), 'v');
        if (preg_match('/^\d+\.\d+\.\d+$/', $version) !== 1) {
            $version = self::DEFAULT_VERSION;
        }

        return sprintf('https://%s/f/v%s.min.js', self::SCRIPT_HOST, $version);
    }

    /**
     * Only https URLs on the Opportify CDN are accepted, so a broken or
     * tampered manifest cannot load a script from anywhere else.
     */
    public static function isAllowedScriptUrl(string $url): bool
    {
        $parts = parse_url($url);

        return is_array($parts)
            && strtolower($parts['scheme'] ?? '') === 'https'
            && strtolower($parts['host'] ?? '') === self::SCRIPT_HOST
            && ! isset($parts['user']) && ! isset($parts['pass'])
            && ! isset($parts['port'])
            && preg_match('/[\s"\'<>]/', $url) !== 1;
    }

    private function fetchManifestUrl(): ?string
    {
        try {
            $response = $this->http->acceptJson()->timeout(1)->connectTimeout(1)->withoutRedirecting()->get(self::MANIFEST_URL);
        } catch (Throwable) {
            return null;
        }

        if ($response->status() !== 200) {
            return null;
        }

        $url = $response->json('scriptUrl');

        return is_string($url) && self::isAllowedScriptUrl($url) ? $url : null;
    }

    /**
     * Logs a cache failure without personal data: only the exception class.
     */
    private function warnCacheFailure(Throwable $e): void
    {
        try {
            PackageLog::channel($this->config, $this->container->make(LogManager::class))
                ?->warning('Opportify Browser Signals could not use the cache ('.$e::class.'). The script URL was resolved without it.');
        } catch (Throwable) {
            // Logging must never break the page either.
        }
    }

    private function viteNonce(): ?string
    {
        $vite = 'Illuminate\Foundation\Vite';
        if (! class_exists($vite) || ! $this->container->bound($vite)) {
            return null;
        }

        $nonce = $this->container->make($vite)->cspNonce();

        return is_string($nonce) ? $nonce : null;
    }
}
