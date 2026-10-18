<?php

declare(strict_types=1);

namespace Callstorm\Resource;

use Callstorm\Paginator;

/**
 * `/campaigns` — create, inspect and drive campaigns.
 */
final class Campaigns extends AbstractResource
{
    /**
     * GET /campaigns (scope `campaign:read`).
     *
     * @param string|null $status DRAFT, SCHEDULED, RUNNING, PAUSED, COMPLETED, STOPPED, ARCHIVED...
     * @param string|null $type   AUDIO, VOICEBOT or AI_AGENT.
     * @param string|null $from   ISO date/time lower bound (creation).
     * @param string|null $to     ISO date/time upper bound (creation).
     * @param string|null $q      Free-text search on the name.
     */
    public function list(
        ?string $status = null,
        ?string $type = null,
        ?string $from = null,
        ?string $to = null,
        ?string $q = null,
        ?int $limit = null,
    ): Paginator {
        return new Paginator($this->client, '/campaigns', [
            'status' => $status,
            'type' => $type,
            'from' => $from,
            'to' => $to,
            'q' => $q,
        ], $limit);
    }

    /**
     * POST /campaigns (scope `campaign:write`). `$input` follows `CampaignDraftInput`
     * (`general`, `templateId` or `config`, `leadListId`).
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed> The created campaign (status DRAFT).
     */
    public function create(array $input, ?string $idempotencyKey = null): array
    {
        return self::asObject($this->client->post('/campaigns', [], $input, self::writeOptions($idempotencyKey)));
    }

    /**
     * GET /campaigns/{id} (scope `campaign:read`).
     *
     * @return array<string, mixed>
     */
    public function get(string $id): array
    {
        return self::asObject($this->client->get('/campaigns/' . self::segment($id)));
    }

    /**
     * PUT /campaigns/{id} (scope `campaign:write`). Only DRAFT campaigns can be updated (409 NOT_DRAFT otherwise).
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>
     */
    public function update(string $id, array $input, ?string $idempotencyKey = null): array
    {
        return self::asObject($this->client->put('/campaigns/' . self::segment($id), [], $input, self::writeOptions($idempotencyKey)));
    }

    /**
     * DELETE /campaigns/{id} (scope `campaign:write`).
     */
    public function delete(string $id, ?string $idempotencyKey = null): void
    {
        $this->client->delete('/campaigns/' . self::segment($id), [], null, self::writeOptions($idempotencyKey));
    }

    /**
     * GET /campaigns/{id}/estimate (scope `campaign:read`): cost estimate and `canLaunch` / `reasons`.
     *
     * @return array<string, mixed>
     */
    public function estimate(string $id): array
    {
        return self::asObject($this->client->get('/campaigns/' . self::segment($id) . '/estimate'));
    }

    /**
     * POST /campaigns/{id}/launch (scope `campaign:launch`). Pass `$startAt` (ISO-8601) to schedule instead of
     * starting right away.
     *
     * @return array<string, mixed>
     */
    public function launch(string $id, ?string $startAt = null, ?string $idempotencyKey = null): array
    {
        $body = $startAt === null ? null : ['startAt' => $startAt];

        return self::asObject($this->client->post('/campaigns/' . self::segment($id) . '/launch', [], $body, self::writeOptions($idempotencyKey)));
    }

    /**
     * POST /campaigns/{id}/pause (scope `campaign:write`).
     *
     * @return array<string, mixed>
     */
    public function pause(string $id, ?string $idempotencyKey = null): array
    {
        return $this->action($id, 'pause', $idempotencyKey);
    }

    /**
     * POST /campaigns/{id}/resume (scope `campaign:write`).
     *
     * @return array<string, mixed>
     */
    public function resume(string $id, ?string $idempotencyKey = null): array
    {
        return $this->action($id, 'resume', $idempotencyKey);
    }

    /**
     * POST /campaigns/{id}/stop (scope `campaign:write`).
     *
     * @return array<string, mixed>
     */
    public function stop(string $id, ?string $idempotencyKey = null): array
    {
        return $this->action($id, 'stop', $idempotencyKey);
    }

    /**
     * POST /campaigns/{id}/archive (scope `campaign:write`).
     *
     * @return array<string, mixed>
     */
    public function archive(string $id, ?string $idempotencyKey = null): array
    {
        return $this->action($id, 'archive', $idempotencyKey);
    }

    /**
     * POST /campaigns/{id}/duplicate (scope `campaign:write`): returns the new DRAFT copy.
     *
     * @return array<string, mixed>
     */
    public function duplicate(string $id, ?string $idempotencyKey = null): array
    {
        return $this->action($id, 'duplicate', $idempotencyKey);
    }

    /**
     * @return array<string, mixed>
     */
    private function action(string $id, string $action, ?string $idempotencyKey): array
    {
        return self::asObject($this->client->post(
            '/campaigns/' . self::segment($id) . '/' . $action,
            [],
            null,
            self::writeOptions($idempotencyKey)
        ));
    }
}
