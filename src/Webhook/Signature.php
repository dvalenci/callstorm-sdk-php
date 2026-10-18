<?php

declare(strict_types=1);

namespace Callstorm\Webhook;

/**
 * HMAC-SHA256 signature of webhook deliveries (`X-Voxcore-Signature: sha256=<hex>`).
 */
final class Signature
{
    public const HEADER = 'X-Voxcore-Signature';
    public const PREFIX = 'sha256=';

    /**
     * Computes the signature header value for a raw body.
     */
    public static function compute(string $rawBody, string $secret): string
    {
        return self::PREFIX . hash_hmac('sha256', $rawBody, $secret);
    }

    /**
     * Verifies a signature in constant time. Accepts the value with or without the `sha256=` prefix.
     */
    public static function verify(string $rawBody, string $signatureHeader, string $secret): bool
    {
        $provided = strtolower(trim($signatureHeader));
        if (str_starts_with($provided, self::PREFIX)) {
            $provided = substr($provided, strlen(self::PREFIX));
        }

        if (preg_match('/^[0-9a-f]{64}$/', $provided) !== 1) {
            return false;
        }

        $expected = hash_hmac('sha256', $rawBody, $secret);

        return hash_equals($expected, $provided);
    }
}
