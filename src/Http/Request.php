<?php

declare(strict_types=1);

namespace Callstorm\Http;

/**
 * Immutable HTTP request handed to a {@see Transport}.
 */
final class Request
{
    /**
     * @param array<string, string> $headers Header name => value.
     */
    public function __construct(
        public readonly string $method,
        public readonly string $url,
        public readonly array $headers = [],
        public readonly ?string $body = null,
    ) {
    }

    /**
     * Returns a header value, looked up case-insensitively.
     */
    public function header(string $name): ?string
    {
        $wanted = strtolower($name);
        foreach ($this->headers as $key => $value) {
            if (strtolower($key) === $wanted) {
                return $value;
            }
        }

        return null;
    }
}
