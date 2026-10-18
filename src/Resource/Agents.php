<?php

declare(strict_types=1);

namespace Callstorm\Resource;

/**
 * `/agents/*` — human agents of the account (contact center) and the session token that lets the Callstorm agent
 * console run embedded in your own CRM (decision #57).
 *
 * Flow for a CRM: when an agent opens the CRM page, the backend calls {@see sessionToken()} with the account's API
 * key (scope `settings:telephony`), renders the page with the token and includes the loader script
 * (`<embedUrl origin>/embed/voxcore-agent.js`, see {@see loaderUrl()}). In the browser,
 * `CallstormAgent.mount({ container, token })` frames the console: the agent connects, pauses, picks the campaign,
 * receives and places calls and saves dispositions exactly as in Callstorm, and the page gets `call.ringing` /
 * `call.connected` / `call.ended` events with the lead for a screen pop.
 */
final class Agents extends AbstractResource
{
    /**
     * GET /agents — every agent of the account with its presence (`status`, `pauseReason`, `campaignId`, `currentCall`…).
     *
     * @return array<int, array<string, mixed>>
     */
    public function list(): array
    {
        return self::asList($this->client->get('/agents'));
    }

    /**
     * GET /agents/{id}.
     *
     * @return array<string, mixed>
     */
    public function get(string $id): array
    {
        return self::asObject($this->client->get('/agents/' . self::segment($id)));
    }

    /**
     * POST /agents — invites the e-mail as a portal user with role `agent` (the person sets a password at first login).
     *
     * @param array{name: string, email: string, extension?: string, cellId?: string} $input
     *
     * @return array<string, mixed> `Agent`
     */
    public function create(array $input, ?string $idempotencyKey = null): array
    {
        return self::asObject($this->client->post('/agents', [], $input, self::writeOptions($idempotencyKey)));
    }

    /**
     * PATCH /agents/{id} — name, extension or cell.
     *
     * @param array{name?: string, extension?: string, cellId?: string} $input
     *
     * @return array<string, mixed>
     */
    public function update(string $id, array $input, ?string $idempotencyKey = null): array
    {
        return self::asObject($this->client->patch('/agents/' . self::segment($id), [], $input, self::writeOptions($idempotencyKey)));
    }

    /**
     * DELETE /agents/{id} — removes the agent and its portal user.
     */
    public function delete(string $id, ?string $idempotencyKey = null): void
    {
        $this->client->delete('/agents/' . self::segment($id), [], null, self::writeOptions($idempotencyKey));
    }

    /**
     * POST /agents/{id}/status — supervisor action: force `AVAILABLE`, `PAUSED` (with `pauseReason`: BREAK, LUNCH,
     * TRAINING, MEETING, ADMIN, SUPERVISOR, OTHER) or `OFFLINE`. The agent's own console does this through the widget.
     *
     * @return array<string, mixed> `Agent`
     */
    public function setStatus(string $id, string $status, ?string $pauseReason = null, ?string $idempotencyKey = null): array
    {
        $body = ['status' => $status];
        if ($pauseReason !== null) {
            $body['pauseReason'] = $pauseReason;
        }

        return self::asObject($this->client->post('/agents/' . self::segment($id) . '/status', [], $body, self::writeOptions($idempotencyKey)));
    }

    /**
     * POST /agents/{id}/sip-credentials — ephemeral credentials for a desk SIP phone (TLS 5061). The embedded console
     * never needs this: it fetches its own credentials with the session token.
     *
     * @return array<string, mixed> `sipUri`, `username`, `password`, `wsUrl`, `tlsHost`, `expiresAt`
     */
    public function sipCredentials(string $id, ?string $idempotencyKey = null): array
    {
        return self::asObject($this->client->post('/agents/' . self::segment($id) . '/sip-credentials', [], null, self::writeOptions($idempotencyKey)));
    }

    /**
     * POST /agents/{id}/session-token — short-lived token for the agent console embedded in your CRM.
     *
     * The token (`vxa_…`) acts as this agent only: presence (available / pause / disconnect), campaign (queue), calls,
     * manual / preview dialing and dispositions — everything the agent does in the Callstorm console — and nothing else
     * of the API. Hand it to the browser (`CallstormAgent.mount({ token })`) and never log it. Audited.
     *
     * @param int|null $ttlSec Lifetime in seconds, 300..43200 (default 28800 = 8 h).
     *
     * @return array{token: string, agentId: string, expiresAt: string, embedUrl: string}
     */
    public function sessionToken(string $id, ?int $ttlSec = null, ?string $idempotencyKey = null): array
    {
        $body = $ttlSec === null ? [] : ['ttlSec' => $ttlSec];

        /** @var array{token: string, agentId: string, expiresAt: string, embedUrl: string} $out */
        $out = self::asObject($this->client->post('/agents/' . self::segment($id) . '/session-token', [], $body, self::writeOptions($idempotencyKey)));

        return $out;
    }

    /**
     * URL of the widget loader script for a {@see sessionToken()} response: `<embedUrl origin>/embed/voxcore-agent.js`.
     *
     * @param array{embedUrl?: string} $sessionToken
     */
    public static function loaderUrl(array $sessionToken): string
    {
        $parts = parse_url($sessionToken['embedUrl'] ?? '');
        $scheme = is_array($parts) && isset($parts['scheme']) ? $parts['scheme'] : 'https';
        $host = is_array($parts) && isset($parts['host']) ? $parts['host'] : 'app.callstorm.ai';
        $port = is_array($parts) && isset($parts['port']) ? ':' . $parts['port'] : '';

        return $scheme . '://' . $host . $port . '/embed/voxcore-agent.js';
    }
}
