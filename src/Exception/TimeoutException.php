<?php

declare(strict_types=1);

namespace Callstorm\Exception;

/**
 * A polling helper (waitUntilReady / waitUntilDone) gave up before the resource reached a final state.
 */
class TimeoutException extends CallstormException
{
    /**
     * @param array<string, mixed> $resource Last representation of the resource that was being polled.
     */
    public function __construct(string $message, private readonly array $resource = [])
    {
        parent::__construct($message);
    }

    /**
     * @return array<string, mixed>
     */
    public function resource(): array
    {
        return $this->resource;
    }
}
