<?php

declare(strict_types=1);

namespace Callstorm\Resource;

/**
 * `/integrations/webhooks` — push subscriptions.
 */
final class Webhooks extends AbstractResource
{
    /** Single calls placed with `POST /calls` only (platform decision #106). */
    public const EVENT_CALL_RINGING = 'call.ringing';
    /** Single calls placed with `POST /calls` only (platform decision #106). */
    public const EVENT_CALL_ANSWERED = 'call.answered';
    public const EVENT_CALL_COMPLETED = 'call.completed';
    /** Alias of `call.completed` when the call ended transferred. */
    public const EVENT_CALL_TRANSFERRED = 'call.transferred';
    public const EVENT_CAMPAIGN_STARTED = 'campaign.started';
    public const EVENT_CAMPAIGN_COMPLETED = 'campaign.completed';
    public const EVENT_CAMPAIGN_PAUSED = 'campaign.paused';
    public const EVENT_CAMPAIGN_STATUS_CHANGED = 'campaign.status_changed';
    public const EVENT_LEAD_LIST_PROCESSED = 'lead_list.processed';
    public const EVENT_BALANCE_LOW = 'balance.low';
    public const EVENT_CREDITS_LOW = 'credits.low';
    public const EVENT_PAYMENT_SUCCEEDED = 'payment.succeeded';

    /** @var string[] Every event name accepted by the API. */
    public const EVENTS = [
        self::EVENT_CALL_RINGING,
        self::EVENT_CALL_ANSWERED,
        self::EVENT_CALL_COMPLETED,
        self::EVENT_CALL_TRANSFERRED,
        self::EVENT_CAMPAIGN_STARTED,
        self::EVENT_CAMPAIGN_COMPLETED,
        self::EVENT_CAMPAIGN_PAUSED,
        self::EVENT_CAMPAIGN_STATUS_CHANGED,
        self::EVENT_LEAD_LIST_PROCESSED,
        self::EVENT_BALANCE_LOW,
        self::EVENT_CREDITS_LOW,
        self::EVENT_PAYMENT_SUCCEEDED,
    ];

    /**
     * GET /integrations/webhooks.
     *
     * @return array<int, array<string, mixed>>
     */
    public function list(): array
    {
        return self::asList($this->client->get('/integrations/webhooks'));
    }

    /**
     * POST /integrations/webhooks (scope `settings:integrations`). The response includes `secret` once:
     * store it, it is needed to verify signatures.
     *
     * @param string   $url    HTTPS endpoint.
     * @param string[] $events See the `EVENT_*` constants.
     *
     * @return array<string, mixed> `{webhookId, url, events, status, secret, createdAt}`
     */
    public function create(string $url, array $events, ?string $idempotencyKey = null): array
    {
        return self::asObject($this->client->post('/integrations/webhooks', [], [
            'url' => $url,
            'events' => array_values($events),
        ], self::writeOptions($idempotencyKey)));
    }

    /**
     * DELETE /integrations/webhooks/{id} (scope `settings:integrations`).
     */
    public function delete(string $id, ?string $idempotencyKey = null): void
    {
        $this->client->delete('/integrations/webhooks/' . self::segment($id), [], null, self::writeOptions($idempotencyKey));
    }
}
