<?php

declare(strict_types=1);

namespace Callstorm\Tests\Support;

use LogicException;
use Callstorm\Exception\TransportException;
use Callstorm\Http\Request;
use Callstorm\Http\Response;
use Callstorm\Http\Transport;

/**
 * Records every request and answers with queued canned responses (or throws queued exceptions).
 */
final class FakeTransport implements Transport
{
    /** @var Request[] */
    public array $requests = [];

    /** @var array<int, Response|TransportException> */
    private array $queue = [];

    public function queue(Response|TransportException ...$responses): self
    {
        foreach ($responses as $response) {
            $this->queue[] = $response;
        }

        return $this;
    }

    public function send(Request $request): Response
    {
        $this->requests[] = $request;

        if ($this->queue === []) {
            throw new LogicException(sprintf('No canned response left for %s %s', $request->method, $request->url));
        }

        $next = array_shift($this->queue);
        if ($next instanceof TransportException) {
            throw $next;
        }

        return $next;
    }

    public function lastRequest(): Request
    {
        if ($this->requests === []) {
            throw new LogicException('No request was sent.');
        }

        return $this->requests[count($this->requests) - 1];
    }

    public function pending(): int
    {
        return count($this->queue);
    }
}
