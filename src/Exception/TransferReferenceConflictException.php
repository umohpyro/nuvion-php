<?php

declare(strict_types=1);

namespace Nuvion\Exception;

/** The `unique_reference` was already used for a different payment (`transfer` holds it). Nothing new was sent. */
final class TransferReferenceConflictException extends NuvionException
{
    /** @param array<string, mixed> $transfer */
    public function __construct(public readonly array $transfer)
    {
        $id = is_string($transfer['id'] ?? null) ? $transfer['id'] : 'unknown';
        parent::__construct(
            "unique_reference was already used by transfer $id, for a different account, amount, currency or payment type. "
            . 'Use a new reference for a new payment.'
        );
    }
}
