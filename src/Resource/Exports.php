<?php

declare(strict_types=1);

namespace Callstorm\Resource;

use Callstorm\Exception\ProcessingFailedException;
use Callstorm\Exception\TimeoutException;

/**
 * `/exports` — asynchronous CSV/XLSX exports of calls.
 */
final class Exports extends AbstractResource
{
    public const FORMAT_CSV = 'CSV';
    public const FORMAT_XLSX = 'XLSX';

    public const STATUS_PENDING = 'PENDING';
    public const STATUS_RUNNING = 'RUNNING';
    public const STATUS_DONE = 'DONE';
    public const STATUS_FAILED = 'FAILED';
    /** @deprecated since 0.2.1: the API never used these names; kept so existing comparisons still compile. */
    public const STATUS_PROCESSING = self::STATUS_RUNNING;
    public const STATUS_READY = self::STATUS_DONE;
    public const STATUS_ERROR = self::STATUS_FAILED;

    /**
     * GET /exports (scope `reports:export`). Returns the full list (not paginated).
     *
     * @return array<int, array<string, mixed>>
     */
    public function list(): array
    {
        return self::asList($this->client->get('/exports'));
    }

    /**
     * POST /exports (scope `reports:export`).
     *
     * @param string               $format  `CSV` or `XLSX`.
     * @param array<string, mixed> $filters Optional `campaignId`, `type`, `from`, `to`, `disposition[]`,
     *                                      `resultCode[]`, `phone`.
     *
     * @return array<string, mixed> The export job (`jobId`, `status`...).
     */
    public function create(string $format, array $filters = [], ?string $idempotencyKey = null): array
    {
        $body = ['format' => strtoupper($format)] + $filters;

        return self::asObject($this->client->post('/exports', [], $body, self::writeOptions($idempotencyKey)));
    }

    /**
     * GET /exports/{id} (scope `reports:export`).
     *
     * @return array<string, mixed>
     */
    public function get(string $id): array
    {
        return self::asObject($this->client->get('/exports/' . self::segment($id)));
    }

    /**
     * Polls GET /exports/{id} until the job is DONE (then `fileUrl` is available).
     *
     * @return array<string, mixed> The DONE job.
     *
     * @throws ProcessingFailedException When the job ends in status FAILED.
     * @throws TimeoutException          When `$timeoutSec` elapses first.
     */
    public function waitUntilDone(string $id, int $timeoutSec = 300, int $intervalSec = 3): array
    {
        $deadline = $this->client->now() + max(0, $timeoutSec);
        $interval = max(1, $intervalSec);

        while (true) {
            $job = $this->get($id);
            $status = isset($job['status']) && is_string($job['status']) ? $job['status'] : '';

            if ($status === self::STATUS_DONE) {
                return $job;
            }
            if ($status === self::STATUS_FAILED) {
                throw new ProcessingFailedException(sprintf('Export %s ended in status FAILED.', $id), $job);
            }
            if ($this->client->now() >= $deadline) {
                throw new TimeoutException(sprintf(
                    'Export %s was not DONE after %d s (last status: %s).',
                    $id,
                    $timeoutSec,
                    $status === '' ? 'unknown' : $status
                ), $job);
            }

            $this->client->sleep((float) $interval);
        }
    }
}
