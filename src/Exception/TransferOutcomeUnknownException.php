<?php

declare(strict_types=1);

namespace Nuvion\Exception;

/**
 * `transfers->send()` got no answer and found no transfer with the reference, so it cannot tell whether money moved.
 * Look the reference up again later, or call `send()` again with the same reference: never with a new one.
 */
final class TransferOutcomeUnknownException extends NuvionException
{
    public function __construct(public readonly string $uniqueReference, ?\Throwable $previous = null)
    {
        parent::__construct(
            "Nuvion did not answer, and no transfer with unique_reference \"$uniqueReference\" was found yet. "
            . 'Check again later, or send again with the same reference, never a new one.',
            0,
            $previous,
        );
    }
}
