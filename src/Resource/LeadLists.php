<?php

declare(strict_types=1);

namespace Callstorm\Resource;

use Callstorm\Exception\ProcessingFailedException;
use Callstorm\Exception\TimeoutException;
use Callstorm\Paginator;

/**
 * `/lead-lists` — uploaded contact lists and their leads.
 */
final class LeadLists extends AbstractResource
{
    public const STATUS_UPLOADED = 'UPLOADED';
    public const STATUS_PROCESSING = 'PROCESSING';
    public const STATUS_READY = 'READY';
    public const STATUS_ERROR = 'ERROR';

    /**
     * GET /lead-lists. Returns the full list (not paginated).
     *
     * @return array<int, array<string, mixed>>
     */
    public function list(): array
    {
        return self::asList($this->client->get('/lead-lists'));
    }

    /**
     * POST /lead-lists (scope `leads:write`). `$input` follows `LeadListInput`:
     * `name`, `country` (ISO-2), `sourceFileKey` (from presign/upload), `columnMapping` (column => `phone` or a
     * variable name) and `consent: true`.
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed> The list in status PROCESSING; poll with {@see waitUntilReady()}.
     */
    public function create(array $input, ?string $idempotencyKey = null): array
    {
        return self::asObject($this->client->post('/lead-lists', [], $input, self::writeOptions($idempotencyKey)));
    }

    /**
     * GET /lead-lists/{id}.
     *
     * @return array<string, mixed>
     */
    public function get(string $id): array
    {
        return self::asObject($this->client->get('/lead-lists/' . self::segment($id)));
    }

    /**
     * DELETE /lead-lists/{id} (scope `leads:write`). 409 IN_USE when a campaign references the list.
     */
    public function delete(string $id, ?string $idempotencyKey = null): void
    {
        $this->client->delete('/lead-lists/' . self::segment($id), [], null, self::writeOptions($idempotencyKey));
    }

    /**
     * GET /lead-lists/{id}/leads — paginated leads of the list.
     */
    public function leads(string $id, ?int $limit = null): Paginator
    {
        return new Paginator($this->client, '/lead-lists/' . self::segment($id) . '/leads', [], $limit);
    }

    /**
     * POST /lead-lists/{id}/leads (scope `leads:write`, platform decision #106) — injects one lead into a READY list
     * (409 `LEAD_LIST_NOT_READY` otherwise). `$lead` is `{phone, phones?, variables?}`: `phone` in E.164 or the national
     * digits of the list's country, `phones` up to 4 extra numbers dialed in order while there is no contact. The lead is
     * seeded into the active campaigns dialing the list; the answer adds their ids in `campaignIds`.
     *
     * @param array<string, mixed> $lead
     *
     * @return array<string, mixed> The lead written plus `campaignIds`.
     */
    public function addLead(string $id, array $lead, ?string $idempotencyKey = null): array
    {
        return self::asObject($this->client->post('/lead-lists/' . self::segment($id) . '/leads', [], $lead, self::writeOptions($idempotencyKey)));
    }

    /**
     * Presigns and uploads a CSV/XLSX file (`kind: leads`). Returns the storage key to use as `sourceFileKey`.
     * The content type is inferred from the extension when not given (csv => text/csv, xlsx => spreadsheet).
     */
    public function uploadFile(string $path, ?string $fileName = null, ?string $contentType = null): string
    {
        return $this->client->files()->upload($path, Files::KIND_LEADS, $fileName, $contentType);
    }

    /**
     * Uploads the file and creates the list in one go. `$input` is a `LeadListInput` without `sourceFileKey`
     * (`name`, `country`, `columnMapping`, `consent`); `consent` defaults to true when omitted.
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed> The list in status PROCESSING.
     */
    public function createFromFile(
        string $path,
        array $input,
        ?string $idempotencyKey = null,
        ?string $fileName = null,
        ?string $contentType = null,
    ): array {
        $key = $this->uploadFile($path, $fileName, $contentType);

        $body = $input;
        $body['sourceFileKey'] = $key;
        if (!array_key_exists('consent', $body)) {
            $body['consent'] = true;
        }

        return $this->create($body, $idempotencyKey);
    }

    /**
     * Polls GET /lead-lists/{id} until the status is READY.
     *
     * @return array<string, mixed> The READY list.
     *
     * @throws ProcessingFailedException When the list ends in status ERROR.
     * @throws TimeoutException          When `$timeoutSec` elapses first.
     */
    public function waitUntilReady(string $id, int $timeoutSec = 300, int $intervalSec = 3): array
    {
        $deadline = $this->client->now() + max(0, $timeoutSec);
        $interval = max(1, $intervalSec);

        while (true) {
            $list = $this->get($id);
            $status = isset($list['status']) && is_string($list['status']) ? $list['status'] : '';

            if ($status === self::STATUS_READY) {
                return $list;
            }
            if ($status === self::STATUS_ERROR) {
                throw new ProcessingFailedException(sprintf('Lead list %s ended in status ERROR.', $id), $list);
            }
            if ($this->client->now() >= $deadline) {
                throw new TimeoutException(sprintf(
                    'Lead list %s was not READY after %d s (last status: %s).',
                    $id,
                    $timeoutSec,
                    $status === '' ? 'unknown' : $status
                ), $list);
            }

            $this->client->sleep((float) $interval);
        }
    }
}
