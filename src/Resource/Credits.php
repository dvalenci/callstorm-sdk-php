<?php

declare(strict_types=1);

namespace Callstorm\Resource;

use Callstorm\Paginator;

/**
 * `/credits/*` and `/pricing` — balance movements, payments, packages and checkout.
 */
final class Credits extends AbstractResource
{
    /**
     * GET /credits/ledger — paginated balance movements.
     *
     * @param string|null $kind PURCHASE, CONSUMPTION, ADJUSTMENT, REFUND or BONUS.
     */
    public function ledger(?string $kind = null, ?int $limit = null): Paginator
    {
        return new Paginator($this->client, '/credits/ledger', ['kind' => $kind], $limit);
    }

    /**
     * GET /credits/payments.
     *
     * @return array<int, array<string, mixed>>
     */
    public function payments(): array
    {
        return self::asList($this->client->get('/credits/payments'));
    }

    /**
     * GET /credits/packages — purchasable credit packages.
     *
     * @return array<int, array<string, mixed>>
     */
    public function packages(): array
    {
        return self::asList($this->client->get('/credits/packages'));
    }

    /**
     * GET /pricing — per-destination prices.
     *
     * @return array<int, array<string, mixed>>
     */
    public function pricing(): array
    {
        return self::asList($this->client->get('/pricing'));
    }

    /**
     * POST /credits/checkout (scope `credits:buy`) — starts a Stripe checkout session.
     *
     * @return array<string, mixed> `{checkoutUrl, sessionId?}`
     */
    public function checkout(string $packageId, ?string $idempotencyKey = null): array
    {
        return self::asObject($this->client->post('/credits/checkout', [], ['packageId' => $packageId], self::writeOptions($idempotencyKey)));
    }
}
