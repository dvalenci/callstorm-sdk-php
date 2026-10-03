<?php

declare(strict_types=1);

namespace VoxCore\Exception;

/**
 * 401 UNAUTHORIZED: missing, revoked or expired API key.
 */
class UnauthorizedException extends ApiException
{
}
