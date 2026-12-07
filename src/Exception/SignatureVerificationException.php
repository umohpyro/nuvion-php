<?php

declare(strict_types=1);

namespace Nuvion\Exception;

/** A webhook whose signature or timestamp did not check out. Respond 400 and do not act on it. */
class SignatureVerificationException extends NuvionException
{
}
