<?php

declare(strict_types=1);

namespace Callstorm\Http;

use Callstorm\Exception\TransportException;

/**
 * Minimal HTTP transport abstraction. Implement it to plug another HTTP client (Guzzle, PSR-18, a fake in tests).
 */
interface Transport
{
    /**
     * Sends the request and returns the raw response, whatever its status code.
     *
     * @throws TransportException On network-level failures (DNS, connection, timeout, TLS).
     */
    public function send(Request $request): Response;
}
