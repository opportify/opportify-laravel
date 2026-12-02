<?php

namespace Opportify\Laravel\Events;

use Opportify\Laravel\FraudProtection\CheckRequest;
use Opportify\Laravel\FraudProtection\Decision;

/**
 * Base class for the events dispatched after a submission is checked.
 */
abstract class CheckEvent
{
    /**
     * @param  string  $source  Where the submission came from: `middleware`, `rule` or your own value.
     */
    public function __construct(
        public readonly CheckRequest $request,
        public readonly Decision $decision,
        public readonly string $source,
    ) {
    }
}
