<?php

declare(strict_types=1);

namespace Nuvion\Exception;

/** 400 or 422: Nuvion refused the request as sent, for a bad field (`validations` names each one) or a state it cannot act on. */
final class InvalidRequestException extends ApiException
{
}
