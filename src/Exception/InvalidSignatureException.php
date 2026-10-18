<?php

declare(strict_types=1);

namespace Callstorm\Exception;

/**
 * The webhook signature is missing or does not match the payload.
 */
class InvalidSignatureException extends CallstormException
{
}
