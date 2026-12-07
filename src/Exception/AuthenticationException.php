<?php

declare(strict_types=1);

namespace Nuvion\Exception;

/** 401: the key is wrong, revoked or for the other environment (sandbox and production keys look alike). */
final class AuthenticationException extends ApiException
{
}
