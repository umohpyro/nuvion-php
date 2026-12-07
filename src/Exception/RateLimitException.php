<?php

declare(strict_types=1);

namespace Nuvion\Exception;

/** 429: too many requests. Reads are retried for you; for a write, Nuvion may or may not have acted. */
final class RateLimitException extends ApiException
{
}
