<?php

declare(strict_types=1);

namespace Nuvion\Exception;

/** 403: the key is valid but may not do this, for example act for an entity that is not its direct child. */
final class PermissionException extends ApiException
{
}
