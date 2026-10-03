<?php

declare(strict_types=1);

namespace VoxCore\Exception;

/**
 * Network-level failure: the request never produced an HTTP response (DNS, connection, timeout, TLS...).
 */
class TransportException extends VoxCoreException
{
}
