<?php

namespace Opportify\Laravel\FraudProtection;

/**
 * The message to show a visitor whose submission is rejected.
 */
final class Rejection
{
    /**
     * @param  string  $key  One of the {@see Guidance} keys, such as `email_disposable`.
     * @param  string  $message  The text for the visitor.
     */
    public function __construct(
        public readonly string $key,
        public readonly string $message,
    ) {
    }

    /**
     * Whether the message belongs on the email field (otherwise it is form-level).
     */
    public function isEmail(): bool
    {
        return Guidance::isEmailKey($this->key);
    }
}
