<?php

declare(strict_types=1);

namespace Callstorm\Exception;

use Callstorm\Http\Response;

/**
 * The API answered with an error status (4xx / 5xx). Specific subclasses exist for the documented error codes.
 */
class ApiException extends CallstormException
{
    /**
     * @param array<string, mixed> $details
     */
    public function __construct(
        private readonly int $status,
        private readonly string $apiCode,
        string $message,
        private readonly array $details = [],
        private readonly ?string $requestId = null,
        private readonly bool $idempotentReplayed = false,
    ) {
        parent::__construct($message, $status);
    }

    /**
     * Builds the most specific exception for a response, mapping by error code first and HTTP status second.
     */
    public static function fromResponse(Response $response): self
    {
        $payload = $response->json();
        $payload = is_array($payload) ? $payload : [];

        $status = $response->status;
        $code = isset($payload['code']) && is_string($payload['code']) ? $payload['code'] : self::defaultCode($status);
        $message = isset($payload['message']) && is_string($payload['message']) && $payload['message'] !== ''
            ? $payload['message']
            : sprintf('HTTP %d %s', $status, $code);
        $details = isset($payload['details']) && is_array($payload['details']) ? $payload['details'] : [];
        $requestId = $response->header('X-Request-Id');
        $replayed = strtolower((string) $response->header('Idempotent-Replayed')) === 'true';

        if ($status === 429 && !isset($details['resetAt']) && $response->header('X-RateLimit-Reset') !== null) {
            $details['resetAt'] = $response->header('X-RateLimit-Reset');
        }

        $class = match (true) {
            $code === 'VALIDATION_ERROR' || $status === 400 => ValidationException::class,
            $code === 'UNAUTHORIZED' || $status === 401 => UnauthorizedException::class,
            $code === 'INSUFFICIENT_CREDITS' || $status === 402 => InsufficientCreditsException::class,
            $code === 'FORBIDDEN' || $status === 403 => ForbiddenException::class,
            $code === 'NOT_FOUND' || $status === 404 => NotFoundException::class,
            in_array($code, ['INVALID_TRANSITION', 'NOT_DRAFT', 'IN_USE', 'CONFLICT'], true) || $status === 409
                => ConflictException::class,
            $code === 'PAYLOAD_TOO_LARGE' || $status === 413 => PayloadTooLargeException::class,
            $code === 'RATE_LIMITED' || $status === 429 => RateLimitedException::class,
            default => self::class,
        };

        return new $class($status, $code, $message, $details, $requestId, $replayed);
    }

    /**
     * HTTP status code of the error response.
     */
    public function status(): int
    {
        return $this->status;
    }

    /**
     * Machine-readable error code (`VALIDATION_ERROR`, `NOT_FOUND`, ...).
     */
    public function apiCode(): string
    {
        return $this->apiCode;
    }

    /**
     * @return array<string, mixed> The `details` object of the error body (may be empty).
     */
    public function details(): array
    {
        return $this->details;
    }

    /**
     * Value of the `X-Request-Id` header, when the API sent one.
     */
    public function requestId(): ?string
    {
        return $this->requestId;
    }

    /**
     * True when the response was replayed from the idempotency store (`Idempotent-Replayed: true`).
     */
    public function idempotentReplayed(): bool
    {
        return $this->idempotentReplayed;
    }

    private static function defaultCode(int $status): string
    {
        return match ($status) {
            400 => 'VALIDATION_ERROR',
            401 => 'UNAUTHORIZED',
            402 => 'INSUFFICIENT_CREDITS',
            403 => 'FORBIDDEN',
            404 => 'NOT_FOUND',
            409 => 'CONFLICT',
            413 => 'PAYLOAD_TOO_LARGE',
            429 => 'RATE_LIMITED',
            default => $status >= 500 ? 'SERVER_ERROR' : 'HTTP_ERROR',
        };
    }
}
