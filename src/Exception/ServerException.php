<?php

declare(strict_types=1);

namespace Nuvion\Exception;

/** 5xx: a fault at Nuvion or a partner. Nuvion may or may not have acted: check before repeating a write. */
final class ServerException extends ApiException
{
}
