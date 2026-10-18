<?php

declare(strict_types=1);

namespace Callstorm\Exception;

/**
 * Network-level failure: the request never produced an HTTP response (DNS, connection, timeout, TLS...).
 */
class TransportException extends CallstormException
{
}
