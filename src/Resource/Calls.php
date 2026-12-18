<?php

declare(strict_types=1);

namespace Callstorm\Resource;

use Callstorm\Paginator;

/**
 * `/calls` — place one call now, call attempts and their details (transcript, recording, answers).
 */
final class Calls extends AbstractResource
{
    public const SORT_NEWEST = 'startedAt:desc';
    public const SORT_OLDEST = 'startedAt:asc';

    /**
     * POST /calls (scope `campaign:launch`, platform decision #106) — places one call now with a template (design).
     * Answers `202 {callId, status: "queued"}`; follow it with {@see get()} (`state` QUEUED → DIALING → IN_CALL → DONE)
     * or the `call.ringing` / `call.answered` / `call.completed` webhooks. 402 without balance, 409 `DNC_NUMBER` for a
     * do-not-call number, 429 `TRUNK_BUSY` (RateLimitedException, honour `Retry-After`) when the trunk has no free
     * channel. Send an idempotency key so a retry never places the call twice.
     *
     * @param array<string, string> $variables      Values of the design's `{{variables}}`.
     * @param string|null           $trunkId        Default: the account's only trunk.
     * @param string|null           $callerId       Default: the first active caller ID of that trunk.
     * @param int|null              $maxDurationSec AI-agent templates only (10–3600 s).
     *
     * @return array<string, mixed> `{callId, status}`
     */
    public function create(
        string $to,
        string $templateId,
        array $variables = [],
        ?string $trunkId = null,
        ?string $callerId = null,
        ?int $maxDurationSec = null,
        ?string $idempotencyKey = null,
    ): array {
        $body = ['to' => $to, 'templateId' => $templateId, 'variables' => (object) $variables];
        if ($trunkId !== null) {
            $body['trunkId'] = $trunkId;
        }
        if ($callerId !== null) {
            $body['callerId'] = $callerId;
        }
        if ($maxDurationSec !== null) {
            $body['maxDurationSec'] = $maxDurationSec;
        }

        return self::asObject($this->client->post('/calls', [], $body, self::writeOptions($idempotencyKey)));
    }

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
     * `recordingUrl` (valid 5 minutes). Answers while a single call is still live (`state` QUEUED / DIALING / IN_CALL).
     *
     * @return array<string, mixed>
     */
    public function get(string $id): array
    {
        return self::asObject($this->client->get('/calls/' . self::segment($id)));
    }
}
