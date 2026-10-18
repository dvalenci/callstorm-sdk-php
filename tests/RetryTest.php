<?php

declare(strict_types=1);

namespace Callstorm\Tests;

use Callstorm\Exception\ApiException;
use Callstorm\Exception\RateLimitedException;
use Callstorm\Exception\TransportException;
use Callstorm\Tests\Support\SdkTestCase;

final class RetryTest extends SdkTestCase
{
    public function testRateLimitedRequestWaitsUntilResetAtThenRetries(): void
    {
        $resetAt = gmdate('Y-m-d\TH:i:s\Z', (int) self::NOW + 7);
        $this->transport->queue(
            self::json(429, ['code' => 'RATE_LIMITED', 'message' => 'slow down', 'details' => ['resetAt' => $resetAt]]),
            self::json(200, ['ok' => true])
        );

        $result = $this->client()->get('/me');

        self::assertSame(['ok' => true], $result);
        self::assertCount(2, $this->transport->requests);
        self::assertCount(1, $this->sleeps);
        self::assertEqualsWithDelta(7.05, $this->sleeps[0], 0.01);
    }

    public function testRateLimitWaitIsCappedAtSixtySeconds(): void
    {
        $resetAt = gmdate('Y-m-d\TH:i:s\Z', (int) self::NOW + 600);
        $this->transport->queue(
            self::json(429, ['code' => 'RATE_LIMITED', 'message' => 'slow down', 'details' => ['resetAt' => $resetAt]]),
            self::json(200, [])
        );

        $this->client()->get('/me');

        self::assertSame([60.0], $this->sleeps);
    }

    public function testRateLimitUsesHeaderWhenBodyHasNoResetAt(): void
    {
        $resetAt = gmdate('Y-m-d\TH:i:s\Z', (int) self::NOW + 3);
        $this->transport->queue(
            self::json(429, ['code' => 'RATE_LIMITED', 'message' => 'slow down'], ['X-RateLimit-Reset' => $resetAt]),
            self::json(200, [])
        );

        $this->client()->get('/me');

        self::assertCount(1, $this->sleeps);
        self::assertEqualsWithDelta(3.05, $this->sleeps[0], 0.01);
    }

    public function testRateLimitedPostWithoutIdempotencyKeyIsStillRetried(): void
    {
        $resetAt = gmdate('Y-m-d\TH:i:s\Z', (int) self::NOW + 1);
        $this->transport->queue(
            self::json(429, ['code' => 'RATE_LIMITED', 'message' => 'slow down', 'details' => ['resetAt' => $resetAt]]),
            self::json(201, ['campaignId' => 'cmp-1'])
        );

        $result = $this->client()->post('/campaigns', [], ['general' => []]);

        self::assertSame('cmp-1', $result['campaignId']);
        self::assertCount(2, $this->transport->requests);
    }

    public function testGivesUpAfterMaxRetriesOnRateLimit(): void
    {
        $resetAt = gmdate('Y-m-d\TH:i:s\Z', (int) self::NOW + 1);
        $limited = self::json(429, ['code' => 'RATE_LIMITED', 'message' => 'slow down', 'details' => ['resetAt' => $resetAt]]);
        $this->transport->queue($limited, $limited, $limited);

        $this->expectException(RateLimitedException::class);

        try {
            $this->client(['maxRetries' => 2])->get('/me');
        } finally {
            self::assertCount(3, $this->transport->requests);
            self::assertCount(2, $this->sleeps);
        }
    }

    public function testGetIsRetriedOnGatewayErrorsWithExponentialBackoff(): void
    {
        $this->transport->queue(
            self::json(502, ['code' => 'BAD_GATEWAY', 'message' => 'bad gateway']),
            self::json(503, ['code' => 'UNAVAILABLE', 'message' => 'unavailable']),
            self::json(200, ['ok' => true])
        );

        $result = $this->client(['maxRetries' => 2])->get('/me');

        self::assertSame(['ok' => true], $result);
        self::assertSame([0.5, 1.0], $this->sleeps);
        self::assertCount(3, $this->transport->requests);
    }

    public function testPostWithoutIdempotencyKeyIsNotRetriedOnGatewayError(): void
    {
        $this->transport->queue(self::json(503, ['code' => 'UNAVAILABLE', 'message' => 'unavailable']));

        try {
            $this->client()->post('/campaigns', [], ['general' => []]);
            self::fail('Expected ApiException');
        } catch (ApiException $exception) {
            self::assertSame(503, $exception->status());
        }

        self::assertCount(1, $this->transport->requests);
        self::assertSame([], $this->sleeps);
    }

    public function testPostWithIdempotencyKeyIsRetriedOnGatewayError(): void
    {
        $this->transport->queue(
            self::json(504, ['code' => 'TIMEOUT', 'message' => 'gateway timeout']),
            self::json(201, ['campaignId' => 'cmp-1'])
        );

        $result = $this->client()->post('/campaigns', [], ['general' => []], ['idempotencyKey' => 'k-1']);

        self::assertSame('cmp-1', $result['campaignId']);
        self::assertCount(2, $this->transport->requests);
        self::assertSame('k-1', $this->transport->requests[1]->header('Idempotency-Key'));
        self::assertSame([0.5], $this->sleeps);
    }

    public function testNetworkErrorIsRetriedForGet(): void
    {
        $this->transport->queue(
            new TransportException('connection reset'),
            self::json(200, ['ok' => true])
        );

        self::assertSame(['ok' => true], $this->client()->get('/me'));
        self::assertSame([0.5], $this->sleeps);
    }

    public function testNetworkErrorIsNotRetriedForPostWithoutIdempotencyKey(): void
    {
        $this->transport->queue(new TransportException('connection reset'));

        $this->expectException(TransportException::class);

        try {
            $this->client()->post('/campaigns', [], ['general' => []]);
        } finally {
            self::assertCount(1, $this->transport->requests);
        }
    }

    public function testNetworkErrorIsRetriedForDeleteWithIdempotencyKey(): void
    {
        $this->transport->queue(new TransportException('timeout'), self::noContent());

        $this->client()->delete('/campaigns/cmp-1', [], null, ['idempotencyKey' => 'del-1']);

        self::assertCount(2, $this->transport->requests);
    }

    public function testMaxRetriesZeroDisablesRetries(): void
    {
        $this->transport->queue(self::json(502, ['code' => 'BAD_GATEWAY', 'message' => 'bad gateway']));

        $this->expectException(ApiException::class);

        try {
            $this->client(['maxRetries' => 0])->get('/me');
        } finally {
            self::assertCount(1, $this->transport->requests);
        }
    }
}
