<?php

declare(strict_types=1);

namespace Nuvion\Exception;

/** 409: the reference was already used. For a transfer, look it up by `unique_reference` rather than sending again. */
final class DuplicateException extends ApiException
{
}
