<?php

namespace Opportify\Laravel\Events;

/**
 * Dispatched for every submission that Fraud Protection scored, whatever the outcome.
 */
class SubmissionChecked extends CheckEvent
{
}
