<?php

declare(strict_types=1);

namespace VoxCore\Exception;

/**
 * The webhook signature is missing or does not match the payload.
 */
class InvalidSignatureException extends VoxCoreException
{
}
