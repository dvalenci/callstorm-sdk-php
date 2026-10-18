<?php

declare(strict_types=1);

namespace Callstorm\Resource;

use Callstorm\Paginator;

/**
 * `/calls` — call attempts and their details (transcript, recording, answers).
 */
final class Calls extends AbstractResource
{
    public const SORT_NEWEST = 'startedAt:desc';
    public const SORT_OLDEST = 'startedAt:asc';

    /**
     * GET /calls (scope `campaign:read`) — paginated.
     *
     * @param string|null $type        AUDIO, VOICEBOT or AI_AGENT.
     * @param string|null $from        ISO date/time lower bound (`startedAt`).
     * @param string|null $to          ISO date/time upper bound (`startedAt`).
     * @param string|null $disposition ANSWERED, NO_ANSWER, BUSY, VOICEMAIL, FAILED, TRANSFERRED...
     * @param string|null $resultCode  Campaign-specific result code (PROMISE, CALLBACK, ...).
     * @param string|null $phone       Exact phone in E.164.
     * @param string|null $sort        `startedAt:desc` (default) or `startedAt:asc`.
     */
    public function list(
        ?string $campaignId = null,
        ?string $type = null,
        ?string $from = null,
        ?string $to = null,
        ?string $disposition = null,
        ?string $resultCode = null,
        ?string $phone = null,
        ?string $sort = null,
        ?int $limit = null,
    ): Paginator {
        return new Paginator($this->client, '/calls', [
            'campaignId' => $campaignId,
            'type' => $type,
            'from' => $from,
            'to' => $to,
            'disposition' => $disposition,
            'resultCode' => $resultCode,
            'phone' => $phone,
            'sort' => $sort,
        ], $limit);
    }

    /**
     * GET /calls/{id} (scope `campaign:read`) — `CallDetail` with transcript, answers and a pre-signed
     * `recordingUrl` (valid 5 minutes).
     *
     * @return array<string, mixed>
     */
    public function get(string $id): array
    {
        return self::asObject($this->client->get('/calls/' . self::segment($id)));
    }
}
