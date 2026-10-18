<?php

declare(strict_types=1);

namespace Callstorm\Resource;

use Callstorm\Paginator;

/**
 * `/dnc` — the account's do-not-call list.
 */
final class Dnc extends AbstractResource
{
    /**
     * GET /dnc — paginated entries.
     *
     * @param string|null $q Search by phone fragment.
     */
    public function list(?string $q = null, ?int $limit = null): Paginator
    {
        return new Paginator($this->client, '/dnc', ['q' => $q], $limit);
    }

    /**
     * POST /dnc (scope `dnc:write`). Each entry is either a phone string in E.164 or
     * `['phoneE164' => '+56...', 'reason' => '...']`.
     *
     * @param array<int, string|array<string, mixed>> $entries
     *
     * @return array<string, mixed> `{added}`
     */
    public function add(array $entries, ?string $idempotencyKey = null): array
    {
        $normalised = [];
        foreach ($entries as $entry) {
            if (is_string($entry)) {
                $normalised[] = ['phoneE164' => $entry];
            } elseif (is_array($entry)) {
                $normalised[] = $entry;
            }
        }

        return self::asObject($this->client->post('/dnc', [], ['entries' => $normalised], self::writeOptions($idempotencyKey)));
    }

    /**
     * DELETE /dnc/{phoneE164} (scope `dnc:write`).
     */
    public function remove(string $phoneE164, ?string $idempotencyKey = null): void
    {
        $this->client->delete('/dnc/' . self::segment($phoneE164), [], null, self::writeOptions($idempotencyKey));
    }
}
