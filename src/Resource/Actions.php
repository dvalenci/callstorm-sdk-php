<?php

declare(strict_types=1);

namespace Callstorm\Resource;

/**
 * `/integrations/actions` — settings of the HTTP actions of the account (platform decision #107): the domains the
 * designs' actions may call and the secrets their templates read as `{{secret:NAME}}`. The actions themselves live in
 * each template's `payload['actions']` (triggers `on_dial`, `on_answer`, `agent_tool`, `on_end`). Writes need the
 * `settings:integrations` scope.
 */
final class Actions extends AbstractResource
{
    public const TRIGGER_ON_DIAL = 'on_dial';
    public const TRIGGER_ON_ANSWER = 'on_answer';
    public const TRIGGER_AGENT_TOOL = 'agent_tool';
    public const TRIGGER_ON_END = 'on_end';

    /**
     * GET /integrations/actions — allowed hosts, secret names (never the values) and the egress IPs of the in-call actions.
     *
     * @return array<string, mixed> `{allowedHosts[], secrets[{name, updatedAt}], egressIps[]?}`
     */
    public function get(): array
    {
        return self::asObject($this->client->get('/integrations/actions'));
    }

    /**
     * PUT /integrations/actions/hosts — replaces the allow-list: exact hosts or `*.example.com`, at most 20. A campaign
     * whose design calls another host cannot launch.
     *
     * @param string[] $allowedHosts
     *
     * @return array<string, mixed>
     */
    public function setHosts(array $allowedHosts, ?string $idempotencyKey = null): array
    {
        return self::asObject($this->client->put('/integrations/actions/hosts', [], ['allowedHosts' => array_values($allowedHosts)], self::writeOptions($idempotencyKey)));
    }

    /**
     * PUT /integrations/actions/secrets/{name} — creates or replaces a secret (`^[A-Z][A-Z0-9_]{0,63}$`, value up to 4 KB,
     * at most 20 per account). The value is write-only.
     *
     * @return array<string, mixed>
     */
    public function setSecret(string $name, string $value, ?string $idempotencyKey = null): array
    {
        return self::asObject($this->client->put('/integrations/actions/secrets/' . self::segment($name), [], ['value' => $value], self::writeOptions($idempotencyKey)));
    }

    /**
     * DELETE /integrations/actions/secrets/{name}.
     *
     * @return array<string, mixed>
     */
    public function deleteSecret(string $name, ?string $idempotencyKey = null): array
    {
        return self::asObject($this->client->delete('/integrations/actions/secrets/' . self::segment($name), [], null, self::writeOptions($idempotencyKey)));
    }
}
