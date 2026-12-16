<?php

namespace NextDeveloper\IAAS\Services\Hypervisors\DigitalOcean;

/**
 * Raised when the DigitalOcean API returns an error (or cannot be reached). Carries the
 * HTTP status so callers can tell a bad/revoked token (401/403) from a transient failure.
 */
class DigitalOceanApiException extends \RuntimeException
{
    public function __construct(string $message, private readonly int $httpStatus = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $httpStatus, $previous);
    }

    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }

    public function isAuthError(): bool
    {
        return in_array($this->httpStatus, [401, 403], true);
    }
}
