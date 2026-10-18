<?php

declare(strict_types=1);

namespace Callstorm\Http;

/**
 * Immutable HTTP response returned by a {@see Transport}.
 */
final class Response
{
    /** @var array<string, string> Lower-cased header name => value. */
    private array $headers = [];

    /**
     * @param array<string, string|string[]> $headers Header name => value (case does not matter).
     */
    public function __construct(
        public readonly int $status,
        array $headers = [],
        public readonly string $body = '',
    ) {
        foreach ($headers as $name => $value) {
            $this->headers[strtolower((string) $name)] = is_array($value) ? implode(', ', $value) : (string) $value;
        }
    }

    /**
     * Returns a header value, looked up case-insensitively.
     */
    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /**
     * @return array<string, string> All headers with lower-cased names.
     */
    public function headers(): array
    {
        return $this->headers;
    }

    public function isSuccess(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    /**
     * Decodes the body as JSON (associative arrays). Returns null when the body is empty or not valid JSON.
     */
    public function json(): mixed
    {
        if (trim($this->body) === '') {
            return null;
        }

        $decoded = json_decode($this->body, true);

        return json_last_error() === JSON_ERROR_NONE ? $decoded : null;
    }
}
