<?php

namespace Opportify\Laravel\Events;

/**
 * Dispatched when a submission scored at or above the configured risk level in monitor mode. The submission continues.
 */
class SubmissionFlagged extends CheckEvent
{
}
