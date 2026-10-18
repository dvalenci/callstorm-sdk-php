<?php

declare(strict_types=1);

namespace Callstorm\Resource;

use Callstorm\Client;

/**
 * Shared helpers for resource classes.
 */
abstract class AbstractResource
{
    public function __construct(protected readonly Client $client)
    {
    }

    /**
     * @return array<string, mixed> Options array for a write request.
     */
    protected static function writeOptions(?string $idempotencyKey): array
    {
        return $idempotencyKey === null ? [] : ['idempotencyKey' => $idempotencyKey];
    }

    /**
     * Encodes a path segment (ids, phone numbers in E.164, ...).
     */
    protected static function segment(string $value): string
    {
        return rawurlencode($value);
    }

    /**
     * Normalises a decoded response into an associative array.
     *
     * @return array<string, mixed>
     */
    protected static function asObject(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    /**
     * Normalises a decoded response into a list.
     *
     * @return array<int, mixed>
     */
    protected static function asList(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        // Some endpoints may wrap lists in `{items: [...]}`; accept both shapes.
        if (isset($value['items']) && is_array($value['items']) && !array_is_list($value)) {
            return array_values($value['items']);
        }

        return array_values($value);
    }
}
