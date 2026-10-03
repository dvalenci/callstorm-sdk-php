<?php

declare(strict_types=1);

namespace VoxCore\Exception;

/**
 * A polling helper (waitUntilReady / waitUntilDone) gave up before the resource reached a final state.
 */
class TimeoutException extends VoxCoreException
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
