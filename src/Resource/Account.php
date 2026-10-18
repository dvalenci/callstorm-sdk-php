<?php

declare(strict_types=1);

namespace Callstorm\Resource;

/**
 * `/account/*` — engine cells, SIP trunks and caller IDs.
 */
final class Account extends AbstractResource
{
    /**
     * GET /account/cells — engine cells available to the account.
     *
     * @return array<int, array<string, mixed>>
     */
    public function cells(): array
    {
        return self::asList($this->client->get('/account/cells'));
    }

    // ----- Trunks ------------------------------------------------------

    /**
     * GET /account/trunks.
     *
     * @return array<int, array<string, mixed>>
     */
    public function trunks(): array
    {
        return self::asList($this->client->get('/account/trunks'));
    }

    /**
     * POST /account/trunks (scope `settings:telephony`). `$input` follows `TrunkInput`
     * (`name`, `ip`, `channels`, `cps`, optional `cellId`, `port`, `transport`, `domain`, `sipUser`, `sipPass`, `prefix`).
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>
     */
    public function createTrunk(array $input, ?string $idempotencyKey = null): array
    {
        return self::asObject($this->client->post('/account/trunks', [], $input, self::writeOptions($idempotencyKey)));
    }

    /**
     * GET /account/trunks/{id}.
     *
     * @return array<string, mixed>
     */
    public function trunk(string $id): array
    {
        return self::asObject($this->client->get('/account/trunks/' . self::segment($id)));
    }

    /**
     * PUT /account/trunks/{id} (scope `settings:telephony`).
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>
     */
    public function updateTrunk(string $id, array $input, ?string $idempotencyKey = null): array
    {
        return self::asObject($this->client->put('/account/trunks/' . self::segment($id), [], $input, self::writeOptions($idempotencyKey)));
    }

    /**
     * DELETE /account/trunks/{id} (scope `settings:telephony`). 409 IN_USE when campaigns use it.
     */
    public function deleteTrunk(string $id, ?string $idempotencyKey = null): void
    {
        $this->client->delete('/account/trunks/' . self::segment($id), [], null, self::writeOptions($idempotencyKey));
    }

    /**
     * POST /account/trunks/{id}/test (scope `settings:telephony`) — SIP OPTIONS probe.
     *
     * @return array<string, mixed> `{ok, error?, latencyMs?}`
     */
    public function testTrunk(string $id): array
    {
        return self::asObject($this->client->post('/account/trunks/' . self::segment($id) . '/test'));
    }

    // ----- Caller IDs --------------------------------------------------

    /**
     * GET /account/caller-ids.
     *
     * @return array<int, array<string, mixed>>
     */
    public function callerIds(): array
    {
        return self::asList($this->client->get('/account/caller-ids'));
    }

    /**
     * POST /account/caller-ids (scope `settings:telephony`).
     *
     * @param string      $e164    DID in E.164.
     * @param string      $country ISO-2 country code.
     * @param string      $trunkId Trunk the number belongs to.
     * @param string|null $label   Friendly name.
     *
     * @return array<string, mixed>
     */
    public function createCallerId(string $e164, string $country, string $trunkId, ?string $label = null, ?string $idempotencyKey = null): array
    {
        $body = ['e164' => $e164, 'country' => $country, 'trunkId' => $trunkId];
        if ($label !== null) {
            $body['label'] = $label;
        }

        return self::asObject($this->client->post('/account/caller-ids', [], $body, self::writeOptions($idempotencyKey)));
    }

    /**
     * PUT /account/caller-ids/{e164} (scope `settings:telephony`).
     *
     * @return array<string, mixed>
     */
    public function updateCallerId(string $e164, string $trunkId, ?string $label = null, ?string $idempotencyKey = null): array
    {
        $body = ['trunkId' => $trunkId];
        if ($label !== null) {
            $body['label'] = $label;
        }

        return self::asObject($this->client->put('/account/caller-ids/' . self::segment($e164), [], $body, self::writeOptions($idempotencyKey)));
    }

    /**
     * DELETE /account/caller-ids/{e164} (scope `settings:telephony`).
     */
    public function deleteCallerId(string $e164, ?string $idempotencyKey = null): void
    {
        $this->client->delete('/account/caller-ids/' . self::segment($e164), [], null, self::writeOptions($idempotencyKey));
    }
}
