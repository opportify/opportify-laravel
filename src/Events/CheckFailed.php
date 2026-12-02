<?php

namespace Opportify\Laravel\Events;

use Opportify\Laravel\Exceptions\ApiException;
use Opportify\Laravel\FraudProtection\CheckRequest;
use Opportify\Laravel\FraudProtection\Decision;

/**
 * Dispatched when the Fraud Protection API could not be reached or returned
 * an error. The submission continues (fail open).
 */
class CheckFailed extends CheckEvent
{
    public function __construct(
        CheckRequest $request,
        Decision $decision,
        string $source,
        public readonly ApiException $exception,
    ) {
        parent::__construct($request, $decision, $source);
    }
}
