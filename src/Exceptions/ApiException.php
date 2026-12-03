<?php

namespace Opportify\Laravel\Exceptions;

use RuntimeException;
use Throwable;

/**
 * An Opportify API call that did not return a usable result.
 *
 * Messages never contain request data, API error messages or the API key,
 * so they are safe to log.
 */
final class ApiException extends RuntimeException
{
    /** {@see $errorCode} when no API key is set. */
    public const NO_API_KEY = 'NO_API_KEY';

    public function __construct(
        string $message,
        public readonly ?int $statusCode = null,
        public readonly ?string $errorCode = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode ?? 0, $previous);
    }

    /**
     * The API answered with a non-2xx status.
     */
    public static function fromStatus(int $statusCode, ?string $errorCode, string $product = 'Fraud Protection'): self
    {
        $reason = match (true) {
            $statusCode === 400 => 'the request was rejected as invalid',
            $statusCode === 401, $statusCode === 403 => 'the API key was rejected; check OPPORTIFY_API_KEY',
            $statusCode === 402 => 'the plan quota is exhausted',
            $statusCode === 429 => 'the rate limit was exceeded',
            $statusCode >= 500 => 'the service is temporarily unavailable',
            default => 'the API returned an unexpected status',
        };

        $message = sprintf('%s API error: %s (HTTP %d', $product, $reason, $statusCode);
        $errorCode = self::safeErrorCode($errorCode);
        if ($errorCode !== null) {
            $message .= ', errorCode '.$errorCode;
        }

        return new self($message.').', $statusCode, $errorCode);
    }

    /**
     * The request did not complete (DNS, connection, timeout).
     */
    public static function transport(Throwable $previous, string $product = 'Fraud Protection'): self
    {
        $kind = (new \ReflectionClass($previous))->getShortName();

        return new self(
            sprintf('%s API could not be reached (%s).', $product, $kind),
            null,
            null,
            $previous,
        );
    }

    /**
     * The API answered 2xx but the body could not be read.
     */
    public static function invalidResponse(string $product = 'Fraud Protection'): self
    {
        return new self($product.' API returned a response the package could not read.');
    }

    /**
     * No API key is set.
     */
    public static function missingApiKey(string $product = 'Fraud Protection'): self
    {
        return new self($product.' API key is not set (OPPORTIFY_API_KEY).', null, self::NO_API_KEY);
    }

    /**
     * Short identifier for logs and decisions, e.g. `http_429` or `transport`.
     */
    public function reasonCode(): string
    {
        if ($this->statusCode !== null) {
            return 'http_'.$this->statusCode;
        }

        if ($this->errorCode === self::NO_API_KEY) {
            return 'no_api_key';
        }

        return $this->getPrevious() !== null ? 'transport' : 'invalid_response';
    }

    /**
     * Keeps only characters that are safe to write to a log.
     */
    public static function safeErrorCode(mixed $code): ?string
    {
        if (! is_string($code)) {
            return null;
        }

        $code = (string) preg_replace('/[^A-Za-z0-9_.\-]/', '', $code);

        return $code === '' ? null : substr($code, 0, 64);
    }
}
