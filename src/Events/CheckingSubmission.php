<?php

namespace Opportify\Laravel\Events;

use Opportify\Laravel\FraudProtection\CheckRequest;

/**
 * Dispatched before a submission is sent to Fraud Protection.
 *
 * Listeners may change {@see $request}, for example to remove a field or the
 * Request Context, or call {@see skip()} to send nothing. A skipped
 * submission is allowed.
 */
class CheckingSubmission
{
    public bool $skipped = false;

    /**
     * @param  string  $source  Where the submission came from: `middleware`, `rule` or your own value.
     */
    public function __construct(
        public CheckRequest $request,
        public readonly string $source,
    ) {
    }

    public function skip(): void
    {
        $this->skipped = true;
    }
}
