<?php

namespace Opportify\Laravel\Rules;

use Closure;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Log\LogManager;
use Illuminate\Support\Facades\App;
use Opportify\Laravel\Exceptions\ApiException;
use Opportify\Laravel\FraudProtection\Guidance;
use Opportify\Laravel\FraudProtection\RiskLevel;
use Opportify\Laravel\Insights\EmailInsights;
use Opportify\Laravel\Support\Messages;
use Opportify\Laravel\Support\PackageLog;

/**
 * Checks an email address with Email Insights.
 *
 * ```php
 * 'email' => ['required', 'email', new OpportifyEmail()],
 * 'email' => 'required|email|opportify_email',
 * ```
 *
 * By default it fails, with a message that tells the visitor what to fix,
 * when Email Insights suggests a correction or reports the address as
 * invalid, disposable, no-reply or undeliverable (`opportify.email.reject`).
 * It adds risk signals on top of Laravel's own `email` rule, which checks
 * the format. API errors pass (fail open).
 */
class OpportifyEmail implements ValidationRule
{
    /**
     * @param  array<string, bool>|null  $reject  Merged over the `opportify.email.reject` setting, for example `['email_role' => true]`.
     * @param  RiskLevel|string|null  $riskLevel  Overrides the `opportify.email.risk_level` setting when not null.
     */
    public function __construct(
        private readonly ?array $reject = null,
        private readonly RiskLevel|string|null $riskLevel = null,
    ) {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || trim($value) === '') {
            return;
        }

        $config = App::make(Config::class);

        try {
            $result = App::make(EmailInsights::class)->analyze($value);
        } catch (ApiException $e) {
            PackageLog::channel($config, App::make(LogManager::class))
                ?->warning($e->getMessage().' The email address was accepted.');

            return;
        }

        $situation = $this->situation($result, $config);
        if ($situation !== null) {
            $fail(Messages::text($config, App::make(Translator::class), $situation[0], $situation[1]));
        }
    }

    /**
     * The message key and placeholders for an Email Insights result, or null
     * when the address passes.
     *
     * @param  array<string, mixed>  $result
     * @return array{0: string, 1: array<string, string>}|null
     */
    public function situation(array $result, Config $config): ?array
    {
        $configured = $config->get('opportify.email.reject', []);
        $reject = array_merge(is_array($configured) ? $configured : [], $this->reject ?? []);
        $only = array_keys(array_filter($reject, static fn (mixed $on, mixed $key): bool => $on === true && is_string($key), ARRAY_FILTER_USE_BOTH));

        $found = Guidance::emailSituation($result, $only);
        if ($found !== null) {
            return $found;
        }

        $threshold = $this->riskLevel instanceof RiskLevel
            ? $this->riskLevel
            : RiskLevel::fromApi($this->riskLevel ?? $config->get('opportify.email.risk_level'));
        if ($threshold === null) {
            return null;
        }

        $report = $result['riskReport'] ?? null;
        $level = RiskLevel::fromApi(is_array($report) ? ($report['level'] ?? null) : null);

        return $level !== null && $level->meetsOrExceeds($threshold) ? [Guidance::GENERIC, []] : null;
    }
}
