<?php

declare(strict_types=1);

namespace Callstorm\Exception;

use DateTimeImmutable;
use Exception;

/**
 * 429 RATE_LIMITED: the per-minute quota of the key is exhausted.
 */
class RateLimitedException extends ApiException
{
    /**
     * ISO-8601 time at which the quota resets (`details.resetAt` or the `X-RateLimit-Reset` header).
     */
    public function resetAt(): ?string
    {
        $value = $this->details()['resetAt'] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Seconds to wait before retrying, computed against the current time (0 when unknown or already passed).
     */
    public function retryAfterSeconds(?float $now = null): float
    {
        $resetAt = $this->resetAt();
        if ($resetAt === null) {
            return 0.0;
        }

        try {
            $reset = (float) (new DateTimeImmutable($resetAt))->format('U.u');
        } catch (Exception) {
            return 0.0;
        }

        return max(0.0, $reset - ($now ?? microtime(true)));
    }
}
