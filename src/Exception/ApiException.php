<?php

declare(strict_types=1);

namespace Nuvion\Exception;

/** Nuvion answered with an error. */
class ApiException extends NuvionException
{
    /**
     * @param string|null $type Nuvion's error type, such as `error_transfer_insufficient_funds`
     * @param array<int, mixed> $validations the fields Nuvion objected to, as it sent them
     * @param string|null $requestId the `x-request-id` header, to quote to Nuvion support
     */
    public function __construct(
        public readonly int $httpStatus,
        public readonly ?string $type,
        string $message,
        public readonly array $validations = [],
        public readonly ?string $requestId = null,
    ) {
        parent::__construct($message, $httpStatus);
    }

    /** 409: the reference was already used. For a transfer, look it up by `unique_reference` rather than sending again. */
    public function isDuplicate(): bool
    {
        return $this->httpStatus === 409;
    }

    /** 408, 429 or 5xx: Nuvion may or may not have acted. Check before repeating a request that moves money. */
    public function isOutcomeUnknown(): bool
    {
        return $this->httpStatus === 408 || $this->httpStatus === 429 || $this->httpStatus >= 500;
    }
}
