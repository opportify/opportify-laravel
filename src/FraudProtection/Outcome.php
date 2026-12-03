<?php

namespace Opportify\Laravel\FraudProtection;

enum Outcome: string
{
    /** Scored below the configured level. */
    case Allowed = 'allowed';

    /** Scored at or above the configured level; blocking is off, so the submission continues. */
    case Flagged = 'flagged';

    /** Scored at or above the configured level and blocking is on. */
    case Blocked = 'blocked';

    /** Not sent for checking (no API key, not enough data, or skipped by an event). */
    case Skipped = 'skipped';

    /** The API call failed; the submission continues (fail open). */
    case Error = 'error';
}
