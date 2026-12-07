<?php

declare(strict_types=1);

namespace Nuvion\Exception;

/**
 * No response arrived (network failure or timeout). For a request that moves money, the outcome is unknown:
 * look the record up by its reference before trying again.
 */
class ConnectionException extends NuvionException
{
}
