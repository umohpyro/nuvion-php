<?php

declare(strict_types=1);

namespace Nuvion\Exception;

/** 400 or 422: Nuvion refused the request. `validations` names each field it objected to. */
final class ValidationException extends ApiException
{
}
