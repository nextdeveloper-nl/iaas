<?php

namespace NextDeveloper\IAAS\Exceptions;

/**
 * Raised by HostDiscoveryService when a pool cannot be inspected. Carries a stable machine
 * readable code (the panel switches on it) and the HTTP status the controller should answer with.
 * The message never contains credentials.
 */
class HostDiscoveryException extends \RuntimeException
{
    public const UNSUPPORTED_VIRTUALIZATION = 'unsupported_virtualization';
    public const HOST_UNREACHABLE           = 'host_unreachable';
    public const INVALID_CREDENTIALS        = 'invalid_credentials';
    public const NOT_A_XEN_POOL             = 'not_a_xen_pool';
    public const DISCOVERY_FAILED           = 'discovery_failed';
    public const ADDRESS_NOT_ALLOWED        = 'address_not_allowed';
    public const HOST_KEY_MISMATCH          = 'host_key_mismatch';

    public function __construct(
        private readonly string $errorCode,
        string $message,
        private readonly int $httpStatus = 422,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }
}
