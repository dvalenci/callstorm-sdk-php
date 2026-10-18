<?php

declare(strict_types=1);

namespace Callstorm\Resource;

/**
 * `/templates` — campaign designs (audio, voicebot flow, AI agent).
 */
final class Templates extends AbstractResource
{
    /**
     * GET /templates. Returns the full list (not paginated).
     *
     * @param string|null $type AUDIO, VOICEBOT or AI_AGENT.
     *
     * @return array<int, array<string, mixed>>
     */
    public function list(?string $type = null): array
    {
        return self::asList($this->client->get('/templates', ['type' => $type]));
    }

    /**
     * POST /templates (scope `templates:write`). `$input` follows `TemplateInput`
     * (`type`, `name`, `language`, `payload`, optional `description`).
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>
     */
    public function create(array $input, ?string $idempotencyKey = null): array
    {
        return self::asObject($this->client->post('/templates', [], $input, self::writeOptions($idempotencyKey)));
    }

    /**
     * GET /templates/{id}.
     *
     * @return array<string, mixed>
     */
    public function get(string $id): array
    {
        return self::asObject($this->client->get('/templates/' . self::segment($id)));
    }

    /**
     * PATCH /templates/{id} (scope `templates:write`). Partial update.
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>
     */
    public function update(string $id, array $input, ?string $idempotencyKey = null): array
    {
        return self::asObject($this->client->patch('/templates/' . self::segment($id), [], $input, self::writeOptions($idempotencyKey)));
    }

    /**
     * DELETE /templates/{id} (scope `templates:write`). 409 IN_USE when a campaign still references it.
     */
    public function delete(string $id, ?string $idempotencyKey = null): void
    {
        $this->client->delete('/templates/' . self::segment($id), [], null, self::writeOptions($idempotencyKey));
    }

    /**
     * POST /templates/{id}/duplicate (scope `templates:write`).
     *
     * @return array<string, mixed>
     */
    public function duplicate(string $id, ?string $idempotencyKey = null): array
    {
        return self::asObject($this->client->post('/templates/' . self::segment($id) . '/duplicate', [], null, self::writeOptions($idempotencyKey)));
    }
}
