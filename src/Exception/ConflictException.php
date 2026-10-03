<?php

declare(strict_types=1);

namespace VoxCore\Exception;

/**
 * 409 INVALID_TRANSITION / NOT_DRAFT / IN_USE. Use {@see apiCode()} to tell them apart.
 */
class ConflictException extends ApiException
{
}
