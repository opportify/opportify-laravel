<?php

namespace Opportify\Laravel\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Opportify\Laravel\FraudProtection\FraudProtection;
use Symfony\Component\HttpFoundation\Response;

/**
 * Checks a submission with Fraud Protection before the controller runs.
 *
 * ```php
 * Route::post('/register', ...)->middleware('opportify.check:registration');
 * Route::post('/contact', ...)->middleware('opportify.check:contactForm,block');
 * ```
 *
 * Parameters: the submission type (default `registration`) and, optionally,
 * `monitor` or `block` to override the `opportify.fraud.mode` setting.
 *
 * In monitor mode the request continues. In block mode a submission at or
 * above the configured risk level gets a validation error with the most
 * specific message: email problems on the `opportify.fraud.email_field`
 * input, connection problems and the generic message on
 * `opportify.fraud.form_error_key`. With `opportify.fraud.guide_email` on, a
 * fixable email problem gets its message even below the risk level. The decision is stored in the request
 * attribute {@see FraudProtection::REQUEST_ATTRIBUTE}, so controllers and the
 * `opportify_fraud` rule can read it without a second API call.
 */
class CheckSubmission
{
    /** HTTP methods that carry a submission. */
    private const METHODS = ['POST', 'PUT', 'PATCH'];

    public function __construct(
        private readonly FraudProtection $fraud,
    ) {
    }

    /**
     * @param  Closure(Request): Response  $next
     *
     * @throws ValidationException when the submission is rejected.
     */
    public function handle(Request $request, Closure $next, string $type = 'registration', ?string $mode = null): Response
    {
        if (! in_array($request->getMethod(), self::METHODS, true)) {
            return $next($request);
        }

        $check = $this->fraud->createRequestFromInput($request, $type);
        $decision = $this->fraud->check($check, 'middleware', self::blockOverride($mode));
        $request->attributes->set(FraudProtection::REQUEST_ATTRIBUTE, $decision);

        $rejection = $this->fraud->rejection($decision);
        if ($rejection !== null) {
            $key = $rejection->isEmail() ? $this->fraud->errorField() : $this->fraud->formErrorKey();

            throw ValidationException::withMessages([$key => $rejection->message]);
        }

        return $next($request);
    }

    private static function blockOverride(?string $mode): ?bool
    {
        return match (strtolower(trim((string) $mode))) {
            'block' => true,
            'monitor' => false,
            '' => null,
            default => throw new \InvalidArgumentException(sprintf('Unknown Fraud Protection mode "%s". Use monitor or block.', $mode)),
        };
    }
}
