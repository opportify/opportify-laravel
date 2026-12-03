<?php

namespace Opportify\Laravel\FraudProtection;

/**
 * Picks the most helpful message for a visitor from the signals in an API
 * response, following the order in Opportify's "Turn Fraud Signals into
 * Helpful Guidance" guide: fixable email problems first, then network
 * problems (only when the overall level is high or highest), then a
 * generic message.
 *
 * Visitors never see the score, the level or factor codes.
 *
 * @see https://www.opportify.ai/docs/fraud-protection/api-implementation-guide
 */
final class Guidance
{
    public const EMAIL_CORRECTION = 'email_correction';

    public const EMAIL_INVALID = 'email_invalid';

    public const EMAIL_DISPOSABLE = 'email_disposable';

    public const EMAIL_NOREPLY = 'email_noreply';

    public const EMAIL_UNDELIVERABLE = 'email_undeliverable';

    public const EMAIL_ROLE = 'email_role';

    public const NETWORK_HIGH_RISK = 'network_high_risk';

    public const NETWORK_BLOCKLISTED = 'network_blocklisted';

    public const NETWORK_UNVERIFIED = 'network_unverified';

    public const GENERIC = 'generic';

    /** Every message key, in decision order. */
    public const KEYS = [
        self::EMAIL_CORRECTION,
        self::EMAIL_INVALID,
        self::EMAIL_DISPOSABLE,
        self::EMAIL_NOREPLY,
        self::EMAIL_UNDELIVERABLE,
        self::EMAIL_ROLE,
        self::NETWORK_HIGH_RISK,
        self::NETWORK_BLOCKLISTED,
        self::NETWORK_UNVERIFIED,
        self::GENERIC,
    ];

    /**
     * The email situation in an email analysis (Fraud Protection's
     * `sources.email`, or an Email Insights response), most specific first.
     *
     * @param  array<mixed>|null  $email
     * @param  list<string>|null  $only  Situations to consider; all when null.
     * @return array{0: string, 1: array<string, string>}|null The message key and its placeholders.
     */
    public static function emailSituation(?array $email, ?array $only = null): ?array
    {
        if ($email === null) {
            return null;
        }

        $signals = is_array($email['addressSignals'] ?? null) ? $email['addressSignals'] : [];
        $allowed = static fn (string $key): bool => $only === null || in_array($key, $only, true);

        $correction = $email['emailCorrection'] ?? null;
        if ($allowed(self::EMAIL_CORRECTION) && is_string($correction) && trim($correction) !== '') {
            return [self::EMAIL_CORRECTION, ['suggestion' => trim($correction)]];
        }

        $checks = [
            self::EMAIL_INVALID => ($email['isFormatValid'] ?? null) === false,
            self::EMAIL_DISPOSABLE => self::lower($email['emailType'] ?? null) === 'disposable',
            self::EMAIL_NOREPLY => ($signals['isNoReply'] ?? null) === true,
            // isDeliverable is a string: "yes", "no" or "unknown".
            self::EMAIL_UNDELIVERABLE => self::lower($email['isDeliverable'] ?? null) === 'no',
            self::EMAIL_ROLE => ($signals['isRoleAddress'] ?? null) === true,
        ];

        foreach ($checks as $key => $matches) {
            if ($matches && $allowed($key)) {
                return [$key, []];
            }
        }

        return null;
    }

    /**
     * The network situation in Fraud Protection's `sources.ip`. Callers only
     * use it when the overall level is high or highest.
     *
     * @param  array<mixed>|null  $ip
     */
    public static function networkSituation(?array $ip): ?string
    {
        if ($ip === null) {
            return null;
        }

        $connection = self::lower($ip['connectionType'] ?? null);
        if ($connection === 'tor' || $connection === 'open-proxy') {
            return self::NETWORK_HIGH_RISK;
        }

        $blocklisted = is_array($ip['blocklisted'] ?? null) ? $ip['blocklisted'] : [];
        if (($blocklisted['isBlockListed'] ?? null) === true) {
            return self::NETWORK_BLOCKLISTED;
        }

        if ($connection === 'cloud-provider' || $connection === 'vpn') {
            return self::NETWORK_UNVERIFIED;
        }

        return null;
    }

    /**
     * The message for a blocked Fraud Protection result: an email message,
     * else a network message when the level is high or highest, else the
     * generic message.
     *
     * @return array{0: string, 1: array<string, string>}
     */
    public static function forBlocked(AnalysisResult $result): array
    {
        $email = self::emailSituation(self::source($result, 'email'));
        if ($email !== null) {
            return $email;
        }

        if ($result->level->meetsOrExceeds(RiskLevel::High)) {
            $network = self::networkSituation(self::source($result, 'ip'));
            if ($network !== null) {
                return [$network, []];
            }
        }

        return [self::GENERIC, []];
    }

    /**
     * The fixable email message for a result that was not blocked, used when
     * the "guide email" setting is on.
     *
     * @return array{0: string, 1: array<string, string>}|null
     */
    public static function forGuidance(AnalysisResult $result, bool $includeRole): ?array
    {
        $fixable = [self::EMAIL_CORRECTION, self::EMAIL_INVALID, self::EMAIL_DISPOSABLE, self::EMAIL_NOREPLY, self::EMAIL_UNDELIVERABLE];
        if ($includeRole) {
            $fixable[] = self::EMAIL_ROLE;
        }

        return self::emailSituation(self::source($result, 'email'), $fixable);
    }

    public static function isEmailKey(string $key): bool
    {
        return str_starts_with($key, 'email_');
    }

    /**
     * @return array<mixed>|null
     */
    private static function source(AnalysisResult $result, string $name): ?array
    {
        $sources = $result->raw['sources'] ?? null;
        $source = is_array($sources) ? ($sources[$name] ?? null) : null;

        return is_array($source) ? $source : null;
    }

    private static function lower(mixed $value): ?string
    {
        return is_string($value) ? strtolower(trim($value)) : null;
    }
}
