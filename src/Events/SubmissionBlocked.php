<?php

namespace Opportify\Laravel\Events;

/**
 * Dispatched when a submission scored at or above the configured risk level in block mode. The submission is rejected.
 */
class SubmissionBlocked extends CheckEvent
{
}
