<?php

declare(strict_types=1);

namespace Callstorm\Exception;

/**
 * An asynchronous resource (lead list, export) ended in status ERROR.
 */
class ProcessingFailedException extends CallstormException
{
    /**
     * @param array<string, mixed> $resource Final representation of the resource.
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
