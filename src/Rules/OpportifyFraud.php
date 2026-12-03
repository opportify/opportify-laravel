<?php

namespace Opportify\Laravel\Rules;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Opportify\Laravel\FraudProtection\Decision;
use Opportify\Laravel\FraudProtection\FraudProtection;
use Opportify\Laravel\FraudProtection\SubmissionType;

/**
 * Checks the whole submission with Fraud Protection while it is validated.
 *
 * ```php
 * 'email' => ['required', 'email', new OpportifyFraud('registration')],
 * 'email' => 'required|email|opportify_fraud:registration',
 * ```
 *
 * It reads the other fields through the `opportify.fraud.fields` map. In
 * monitor mode (the default) it fails only for fixable email problems when
 * `opportify.fraud.guide_email` is on; in block mode it also fails when the
 * risk level is at or above the configured level, with the most specific
 * message (see {@see \Opportify\Laravel\FraudProtection\Guidance}). When the
 * `opportify.check` middleware already checked the request, its decision
 * is reused and no second API call is made. API errors pass (fail open).
 */
class OpportifyFraud implements DataAwareRule, ValidationRule
{
    /** @var array<array-key, mixed> */
    private array $data = [];

    /**
     * @param  bool|null  $block  Overrides the `opportify.fraud.mode` setting when not null.
     */
    public function __construct(
        private readonly SubmissionType|string $type = SubmissionType::Registration,
        private readonly ?bool $block = null,
    ) {
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $fraud = App::make(FraudProtection::class);
        $decision = $this->decision($fraud, $value);

        // Email guidance is for a visitor's own submission, not for console
        // imports or other requests that do not post a form.
        $request = App::bound('request') ? App::make('request') : null;
        $guidance = $request instanceof Request && in_array($request->getMethod(), ['POST', 'PUT', 'PATCH'], true);

        $rejection = $fraud->rejection($decision, $guidance);
        if ($rejection !== null) {
            $fail($rejection->message);
        }
    }

    /**
     * Checks the submission, or returns the decision the middleware made.
     */
    public function decision(FraudProtection $fraud, mixed $value = null): Decision
    {
        $request = App::bound('request') ? App::make('request') : null;
        if (! $request instanceof Request) {
            $request = new Request();
        }

        $existing = $request->attributes->get(FraudProtection::REQUEST_ATTRIBUTE);
        if ($existing instanceof Decision) {
            return $existing;
        }

        $check = $fraud->createRequestFromInput($request, $this->type, $this->data);
        if ($check->email === null && is_string($value) && str_contains($value, '@')) {
            $check->email = $value;
        }

        $decision = $fraud->check($check, 'rule', $this->block);
        $request->attributes->set(FraudProtection::REQUEST_ATTRIBUTE, $decision);

        return $decision;
    }
}
