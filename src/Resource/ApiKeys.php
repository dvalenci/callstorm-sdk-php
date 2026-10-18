<?php

declare(strict_types=1);

namespace Callstorm\Resource;

/**
 * `/account/api-keys` — manage API keys. Note: an API key can never create or revoke keys; these endpoints
 * require a session with the `settings:integrations` permission.
 */
final class ApiKeys extends AbstractResource
{
    /**
     * GET /account/api-keys.
     *
     * @return array<int, array<string, mixed>>
     */
    public function list(): array
    {
        return self::asList($this->client->get('/account/api-keys'));
    }

    /**
     * POST /account/api-keys. The response includes `token` once.
     *
     * @param string[]    $scopes          Permissions such as `campaign:read`, `campaign:write`, `campaign:launch`.
     * @param string|null $expiresAt       ISO-8601 expiry.
     * @param int|null    $rateLimitPerMin 10..6000 (default 600).
     *
     * @return array<string, mixed> `ApiKey` plus `token`.
     */
    public function create(string $name, array $scopes, ?string $expiresAt = null, ?int $rateLimitPerMin = null, ?string $idempotencyKey = null): array
    {
        $body = ['name' => $name, 'scopes' => array_values($scopes)];
        if ($expiresAt !== null) {
            $body['expiresAt'] = $expiresAt;
        }
        if ($rateLimitPerMin !== null) {
            $body['rateLimitPerMin'] = $rateLimitPerMin;
        }

        return self::asObject($this->client->post('/account/api-keys', [], $body, self::writeOptions($idempotencyKey)));
    }

    /**
     * DELETE /account/api-keys/{id} — revokes the key immediately.
     */
    public function delete(string $id, ?string $idempotencyKey = null): void
    {
        $this->client->delete('/account/api-keys/' . self::segment($id), [], null, self::writeOptions($idempotencyKey));
    }
}
