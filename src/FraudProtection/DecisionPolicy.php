<?php

namespace Opportify\Laravel\FraudProtection;

/**
 * Turns an API result into a decision using the site's settings.
 *
 * Results are advisory: unless blocking is turned on, a risky result is only
 * flagged (logged) and the submission continues.
 */
final class DecisionPolicy
{
    public function __construct(
        public readonly bool $blockingEnabled,
        public readonly RiskLevel $threshold,
    ) {
    }

    public function decide(AnalysisResult $result): Decision
    {
        if (! $result->level->meetsOrExceeds($this->threshold)) {
            return new Decision(Outcome::Allowed, $result);
        }

        return new Decision($this->blockingEnabled ? Outcome::Blocked : Outcome::Flagged, $result);
    }
}
