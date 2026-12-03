<?php

namespace Opportify\Laravel\FraudProtection;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Request;
use Illuminate\Log\LogManager;
use Opportify\Laravel\Events\CheckFailed;
use Opportify\Laravel\Events\CheckingSubmission;
use Opportify\Laravel\Events\SubmissionBlocked;
use Opportify\Laravel\Events\SubmissionChecked;
use Opportify\Laravel\Events\SubmissionFlagged;
use Opportify\Laravel\Exceptions\ApiException;
use Opportify\Laravel\OpportifyServiceProvider;
use Opportify\Laravel\Support\Messages;
use Opportify\Laravel\Support\PackageLog;
use Opportify\Laravel\Support\Text;

/**
 * Checks submissions with Fraud Protection. Reached through
 * `Opportify::fraud()`.
 *
 * The service holds no request state: every method takes the request it
 * works on and reads the configuration when it is called, so it is safe as
 * a singleton under Laravel Octane.
 *
 * ```php
 * use Opportify\Laravel\Facades\Opportify;
 *
 * $check = Opportify::fraud()->createRequest($request, 'leadCapture');
 * $check->email = $request->input('work_email');
 * $decision = Opportify::fraud()->check($check);
 *
 * if ($decision->isBlocked()) {
 *     // reject the submission
 * }
 * ```
 */
class FraudProtection
{
    /** Request attribute holding the decision for the current request. */
    public const REQUEST_ATTRIBUTE = 'opportify.decision';

    /** Inputs written into the form by the Opportify browser script. */
    public const TOKEN_INPUT = 'opportifyToken';

    public const FORM_UUID_INPUT = 'opportifyFormUUID';

    public function __construct(
        private readonly Config $config,
        private readonly Dispatcher $events,
        private readonly HttpFactory $http,
        private readonly LogManager $log,
        private readonly Translator $translator,
    ) {
    }

    /**
     * Whether an API key is set.
     */
    public function isConfigured(): bool
    {
        return $this->apiKey() !== '';
    }

    /**
     * A client for the analyze endpoint, built from the current configuration.
     */
    public function client(): FraudProtectionClient
    {
        return new FraudProtectionClient(
            $this->http,
            $this->apiKey(),
            $this->timeout(),
            'opportify-laravel/'.OpportifyServiceProvider::version(),
        );
    }

    /**
     * Sends a payload to the API and returns the result. Unlike
     * {@see check()}, this throws when the call fails.
     *
     * @param  CheckRequest|array<string, mixed>  $payload
     *
     * @throws ApiException
     */
    public function analyze(CheckRequest|array $payload): AnalysisResult
    {
        return $this->client()->analyze($payload instanceof CheckRequest ? $payload->toPayload() : $payload);
    }

    /**
     * Creates a request for a visitor's submission: their IP address, the
     * Request Context headers (unless turned off) and, when the form posted
     * them, the browser script's token and form ID together with the page
     * hostname as `origin`.
     */
    public function createRequest(Request $request, SubmissionType|string $type = SubmissionType::Registration): CheckRequest
    {
        $check = new CheckRequest(self::submissionType($type));
        $check->userIp = $request->ip();

        if ($this->config->get('opportify.fraud.request_context', true)) {
            $check->requestContext = RequestContext::fromRequest($request);
        }

        $token = $request->input(self::TOKEN_INPUT);
        $formUuid = $request->input(self::FORM_UUID_INPUT);
        if (is_string($token) && $token !== '' && is_string($formUuid) && $formUuid !== '') {
            $check->opportifyToken = $token;
            $check->opportifyFormUUID = $formUuid;
            $appUrl = $this->config->get('app.url');
            $check->origin = RequestContext::originFromRequest($request, is_string($appUrl) ? $appUrl : null);
        }

        return $check;
    }

    /**
     * Creates a request and fills it from submitted fields, using the
     * `opportify.fraud.fields` map.
     *
     * @param  array<array-key, mixed>|null  $input  The submitted fields; the request input when null.
     */
    public function createRequestFromInput(Request $request, SubmissionType|string $type = SubmissionType::Registration, ?array $input = null): CheckRequest
    {
        $check = $this->createRequest($request, $type);
        $input ??= $request->all();

        $fields = $this->config->get('opportify.fraud.fields', []);
        foreach (is_array($fields) ? $fields : [] as $property => $names) {
            if (! is_string($property) || ! property_exists($check, $property) || ! self::isTextProperty($property)) {
                continue;
            }

            foreach ((array) $names as $name) {
                $text = Text::flatten(data_get($input, (string) $name));
                if (trim($text) !== '') {
                    $check->{$property} = $text;
                    break;
                }
            }
        }

        return $check;
    }

    /**
     * Checks a submission. Never throws: when the key is missing or the API
     * cannot be reached, the decision lets the submission continue.
     *
     * @param  string  $source  Where the submission came from, passed to events.
     * @param  bool|null  $block  Whether a result at or above the risk level blocks the submission. Null uses the `mode` setting.
     */
    public function check(CheckRequest $request, string $source = 'custom', ?bool $block = null): Decision
    {
        $before = new CheckingSubmission($request, $source);
        $this->events->dispatch($before);
        $request = $before->request;

        $exception = null;
        if ($before->skipped) {
            $decision = Decision::skipped('event');
        } elseif (! $this->isConfigured()) {
            $decision = Decision::skipped('no_api_key');
        } elseif (! $request->isCheckable()) {
            $decision = Decision::skipped('no_email_or_ip');
        } else {
            try {
                $result = $this->analyze($request);
                $decision = (new DecisionPolicy($block ?? $this->blocks(), $this->riskLevel()))->decide($result);
            } catch (ApiException $e) {
                // Fail open: a fraud check must never stop an application's forms working.
                $exception = $e;
                $decision = Decision::error($e->reasonCode());
            }
        }

        $this->dispatchResult($request, $decision, $source, $exception);
        $this->logDecision($request, $decision, $source, $exception);

        return $decision;
    }

    /**
     * What to tell the visitor about a decision, or null when the submission
     * may continue.
     *
     * A blocked submission gets the most specific message (see
     * {@see Guidance::forBlocked()}). When `opportify.fraud.guide_email` is on
     * and `$guidance` is true, a submission that was not blocked still gets
     * a message for a fixable email problem, such as a typo with a suggested
     * correction or a disposable address.
     *
     * @param  bool  $guidance  Whether email guidance may apply: true for a visitor's own submission.
     */
    public function rejection(Decision $decision, bool $guidance = true): ?Rejection
    {
        $result = $decision->result;
        if ($result === null) {
            return null;
        }

        if ($decision->isBlocked()) {
            [$key, $replace] = Guidance::forBlocked($result);
        } elseif ($guidance && $this->config->get('opportify.fraud.guide_email', false)) {
            $found = Guidance::forGuidance($result, (bool) $this->config->get('opportify.fraud.guide_role_address', false));
            if ($found === null) {
                return null;
            }
            [$key, $replace] = $found;
        } else {
            return null;
        }

        return new Rejection($key, $this->message($key, $replace));
    }

    /**
     * A visitor message by {@see Guidance} key.
     *
     * @param  array<string, string>  $replace
     */
    public function message(string $key, array $replace = []): string
    {
        return Messages::text($this->config, $this->translator, $key, $replace);
    }

    /**
     * The generic message shown when a submission is blocked and no more
     * specific message applies.
     */
    public function blockedMessage(): string
    {
        return $this->message(Guidance::GENERIC);
    }

    /**
     * The key that gets form-level messages (network problems and the
     * generic message).
     */
    public function formErrorKey(): string
    {
        $key = $this->config->get('opportify.fraud.form_error_key');

        return is_string($key) && $key !== '' ? $key : $this->errorField();
    }

    /**
     * The email input, which gets email messages.
     */
    public function errorField(): string
    {
        $field = $this->config->get('opportify.fraud.email_field');

        return is_string($field) && $field !== '' ? $field : 'email';
    }

    /**
     * Whether the `mode` setting is `block`.
     */
    public function blocks(): bool
    {
        $mode = $this->config->get('opportify.fraud.mode', 'monitor');

        return is_string($mode) && strtolower(trim($mode)) === 'block';
    }

    /**
     * The configured risk level; `highest` when the setting is not a known level.
     */
    public function riskLevel(): RiskLevel
    {
        return RiskLevel::fromApi($this->config->get('opportify.fraud.risk_level')) ?? RiskLevel::Highest;
    }

    public static function submissionType(SubmissionType|string $type): SubmissionType
    {
        if ($type instanceof SubmissionType) {
            return $type;
        }

        foreach (SubmissionType::cases() as $case) {
            if (strcasecmp($case->value, trim($type)) === 0) {
                return $case;
            }
        }

        throw new \InvalidArgumentException(sprintf(
            'Unknown submission type "%s". Use one of: %s.',
            $type,
            implode(', ', array_map(static fn (SubmissionType $case): string => $case->value, SubmissionType::cases())),
        ));
    }

    private function dispatchResult(CheckRequest $request, Decision $decision, string $source, ?ApiException $exception): void
    {
        if ($exception !== null) {
            $this->events->dispatch(new CheckFailed($request, $decision, $source, $exception));

            return;
        }

        if ($decision->result === null) {
            return;
        }

        $this->events->dispatch(new SubmissionChecked($request, $decision, $source));

        match ($decision->outcome) {
            Outcome::Flagged => $this->events->dispatch(new SubmissionFlagged($request, $decision, $source)),
            Outcome::Blocked => $this->events->dispatch(new SubmissionBlocked($request, $decision, $source)),
            default => null,
        };
    }

    private function logDecision(CheckRequest $request, Decision $decision, string $source, ?ApiException $exception): void
    {
        $logger = PackageLog::channel($this->config, $this->log);
        if ($logger === null) {
            return;
        }

        if ($exception !== null) {
            $logger->warning($exception->getMessage().' The submission was allowed. source='.$source);

            return;
        }

        $logger->info($decision->summary($request->submissionType).' source='.$source);
    }

    private function apiKey(): string
    {
        $key = $this->config->get('opportify.api_key');

        return is_string($key) ? trim($key) : '';
    }

    private function timeout(): float
    {
        $timeout = $this->config->get('opportify.timeout', 3);

        return is_numeric($timeout) ? max(0.5, min(30.0, (float) $timeout)) : 3.0;
    }

    private static function isTextProperty(string $property): bool
    {
        return ! in_array($property, ['requestContext', 'formData', 'opportifyToken', 'opportifyFormUUID', 'origin', 'submissionType', 'userIp'], true);
    }
}
