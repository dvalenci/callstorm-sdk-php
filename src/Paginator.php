<?php

declare(strict_types=1);

namespace Callstorm;

use Generator;
use IteratorAggregate;

/**
 * Lazily walks a cursor-paginated collection (`{items, nextCursor}`).
 *
 * ```php
 * $calls = $client->calls()->list(campaignId: 'cmp-1', limit: 100);
 * foreach ($calls as $call) { ... }            // every item, every page
 * foreach ($calls->pages() as $page) { ... }   // page by page
 * $first = $calls->firstPage();                // one request only
 * ```
 *
 * @implements IteratorAggregate<int, array<string, mixed>>
 */
final class Paginator implements IteratorAggregate
{
    /**
     * @param array<string, mixed> $query Query parameters sent with every page (without `cursor`).
     */
    public function __construct(
        private readonly Client $client,
        private readonly string $path,
        private readonly array $query = [],
        private readonly ?int $limit = null,
    ) {
    }

    /**
     * Fetches a single page. `$cursor` null returns the first one.
     *
     * @return array{items: array<int, array<string, mixed>>, nextCursor: ?string}
     */
    public function page(?string $cursor = null): array
    {
        $query = $this->query;
        if ($this->limit !== null) {
            $query['limit'] = $this->limit;
        }
        if ($cursor !== null && $cursor !== '') {
            $query['cursor'] = $cursor;
        }

        $response = $this->client->get($this->path, $query);
        if (!is_array($response)) {
            return ['items' => [], 'nextCursor' => null];
        }

        $items = isset($response['items']) && is_array($response['items']) ? array_values($response['items']) : [];
        $next = $response['nextCursor'] ?? null;

        return [
            'items' => $items,
            'nextCursor' => is_string($next) && $next !== '' ? $next : null,
        ];
    }

    /**
     * First page only (one request).
     *
     * @return array{items: array<int, array<string, mixed>>, nextCursor: ?string}
     */
    public function firstPage(): array
    {
        return $this->page(null);
    }

    /**
     * Yields every page, following `nextCursor` until it is absent.
     *
     * @return Generator<int, array{items: array<int, array<string, mixed>>, nextCursor: ?string}>
     */
    public function pages(): Generator
    {
        $cursor = null;
        do {
            $page = $this->page($cursor);
            yield $page;
            $cursor = $page['nextCursor'];
        } while ($cursor !== null);
    }

    /**
     * Yields every item of every page.
     *
     * @return Generator<int, array<string, mixed>>
     */
    public function items(): Generator
    {
        foreach ($this->pages() as $page) {
            foreach ($page['items'] as $item) {
                yield $item;
            }
        }
    }

    /**
     * Collects up to `$max` items into an array (loads pages until the limit is reached).
     *
     * @return array<int, array<string, mixed>>
     */
    public function all(int $max = PHP_INT_MAX): array
    {
        if ($max <= 0) {
            return [];
        }

        $collected = [];
        foreach ($this->items() as $item) {
            $collected[] = $item;
            if (count($collected) >= $max) {
                break;
            }
        }

        return $collected;
    }

    /**
     * @return Generator<int, array<string, mixed>>
     */
    public function getIterator(): Generator
    {
        return $this->items();
    }
}
