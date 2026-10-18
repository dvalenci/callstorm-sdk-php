<?php

declare(strict_types=1);

namespace Callstorm\Tests;

use Callstorm\Client;
use Callstorm\Exception\ProcessingFailedException;
use Callstorm\Exception\TimeoutException;
use Callstorm\Tests\Support\SdkTestCase;

final class ExportsTest extends SdkTestCase
{
    public function testCreateSendsFormatAndFilters(): void
    {
        $this->transport->queue(self::json(201, ['jobId' => 'job-1', 'status' => 'PENDING', 'format' => 'CSV']));

        $job = $this->client()->exports()->create('csv', ['campaignId' => 'cmp-1', 'disposition' => ['ANSWERED']], 'exp-1');

        self::assertSame('job-1', $job['jobId']);
        $request = $this->transport->lastRequest();
        self::assertSame(Client::DEFAULT_BASE_URL . '/exports', $request->url);
        self::assertSame('exp-1', $request->header('Idempotency-Key'));
        self::assertSame(
            ['format' => 'CSV', 'campaignId' => 'cmp-1', 'disposition' => ['ANSWERED']],
            self::decodeBody($request->body)
        );
    }

    public function testListReturnsPlainArray(): void
    {
        $this->transport->queue(self::json(200, [['jobId' => 'a'], ['jobId' => 'b']]));

        $jobs = $this->client()->exports()->list();

        self::assertSame([['jobId' => 'a'], ['jobId' => 'b']], $jobs);
    }

    public function testWaitUntilDoneReturnsReadyJob(): void
    {
        $this->transport->queue(
            self::json(200, ['jobId' => 'job-1', 'status' => 'PROCESSING']),
            self::json(200, ['jobId' => 'job-1', 'status' => 'DONE', 'fileUrl' => 'https://files/x.csv'])
        );

        $job = $this->client()->exports()->waitUntilDone('job-1', 60, 5);

        self::assertSame('https://files/x.csv', $job['fileUrl']);
        self::assertSame([5.0], $this->sleeps);
        self::assertSame(Client::DEFAULT_BASE_URL . '/exports/job-1', $this->transport->lastRequest()->url);
    }

    public function testWaitUntilDoneThrowsOnError(): void
    {
        $this->transport->queue(self::json(200, ['jobId' => 'job-1', 'status' => 'FAILED']));

        $this->expectException(ProcessingFailedException::class);

        $this->client()->exports()->waitUntilDone('job-1');
    }

    public function testWaitUntilDoneTimesOut(): void
    {
        $pending = self::json(200, ['jobId' => 'job-1', 'status' => 'PENDING']);
        $this->transport->queue($pending, $pending);

        $this->expectException(TimeoutException::class);

        $this->client()->exports()->waitUntilDone('job-1', 1, 1);
    }
}
