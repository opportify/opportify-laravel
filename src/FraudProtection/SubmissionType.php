<?php

namespace Opportify\Laravel\FraudProtection;

/**
 * Documented values of the `submissionType` request field.
 *
 * @see https://www.opportify.ai/docs/api-reference/fraud-intel/analyze-fraud
 */
enum SubmissionType: string
{
    case Registration = 'registration';
    case Trial = 'trial';
    case ContactForm = 'contactForm';
    case Checkout = 'checkout';
    case LeadCapture = 'leadCapture';
    case Subscription = 'subscription';
    case Support = 'support';
}
