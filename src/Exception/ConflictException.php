<?php

declare(strict_types=1);

namespace Callstorm\Exception;

/**
 * 409 INVALID_TRANSITION / NOT_DRAFT / IN_USE. Use {@see apiCode()} to tell them apart.
 */
class ConflictException extends ApiException
{
}
