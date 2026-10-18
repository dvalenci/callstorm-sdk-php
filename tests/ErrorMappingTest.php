<?php

declare(strict_types=1);

namespace Callstorm\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Callstorm\Exception\ApiException;
use Callstorm\Exception\ConflictException;
use Callstorm\Exception\ForbiddenException;
use Callstorm\Exception\InsufficientCreditsException;
use Callstorm\Exception\NotFoundException;
use Callstorm\Exception\PayloadTooLargeException;
use Callstorm\Exception\RateLimitedException;
use Callstorm\Exception\UnauthorizedException;
use Callstorm\Exception\ValidationException;
use Callstorm\Http\Response;
use Callstorm\Tests\Support\SdkTestCase;

final class ErrorMappingTest extends SdkTestCase
{
    /**
     * @return iterable<string, array{int, string, class-string<ApiException>}>
     */
    public static function errorProvider(): iterable
    {
        yield 'validation' => [400, 'VALIDATION_ERROR', ValidationException::class];
        yield 'unauthorized' => [401, 'UNAUTHORIZED', UnauthorizedException::class];
        yield 'insufficient credits' => [402, 'INSUFFICIENT_CREDITS', InsufficientCreditsException::class];
        yield 'forbidden' => [403, 'FORBIDDEN', ForbiddenException::class];
        yield 'not found' => [404, 'NOT_FOUND', NotFoundException::class];
        yield 'invalid transition' => [409, 'INVALID_TRANSITION', ConflictException::class];
        yield 'not draft' => [409, 'NOT_DRAFT', ConflictException::class];
        yield 'in use' => [409, 'IN_USE', ConflictException::class];
        yield 'payload too large' => [413, 'PAYLOAD_TOO_LARGE', PayloadTooLargeException::class];
        yield 'rate limited' => [429, 'RATE_LIMITED', RateLimitedException::class];
        yield 'server error' => [500, 'INTERNAL', ApiException::class];
    }

    /**
     * @param class-string<ApiException> $expectedClass
     */
    #[DataProvider('errorProvider')]
    public function testMapsStatusAndCodeToException(int $status, string $code, string $expectedClass): void
    {
        $this->transport->queue(self::json($status, [
            'code' => $code,
            'message' => 'Boom',
            'details' => ['foo' => 'bar'],
        ], ['X-Request-Id' => 'req-1']));

        try {
            $this->client(['maxRetries' => 0])->get('/campaigns/x');
            self::fail('Expected ' . $expectedClass);
        } catch (ApiException $exception) {
            self::assertInstanceOf($expectedClass, $exception);
            self::assertSame($status, $exception->status());
            self::assertSame($code, $exception->apiCode());
            self::assertSame('Boom', $exception->getMessage());
            self::assertSame('bar', $exception->details()['foo']);
            self::assertSame('req-1', $exception->requestId());
            self::assertFalse($exception->idempotentReplayed());
        }
    }

    public function testStatusAloneIsEnoughWhenBodyIsNotJson(): void
    {
        $this->transport->queue(new Response(404, [], 'not found'));

        $this->expectException(NotFoundException::class);

        $this->client()->get('/campaigns/missing');
    }

    public function testValidationIssuesAreExposed(): void
    {
        $this->transport->queue(self::json(400, [
            'code' => 'VALIDATION_ERROR',
            'message' => 'Datos inválidos',
            'details' => ['issues' => [['path' => 'general.name', 'message' => 'Required']]],
        ]));

        try {
            $this->client()->post('/campaigns', [], ['general' => []]);
            self::fail('Expected ValidationException');
        } catch (ValidationException $exception) {
            self::assertSame([['path' => 'general.name', 'message' => 'Required']], $exception->issues());
        }
    }

    public function testForbiddenExposesRequiredScope(): void
    {
        $this->transport->queue(self::json(403, [
            'code' => 'FORBIDDEN',
            'message' => 'Missing scope',
            'details' => ['requiredScope' => 'campaign:launch'],
        ]));

        try {
            $this->client()->post('/campaigns/cmp-1/launch');
            self::fail('Expected ForbiddenException');
        } catch (ForbiddenException $exception) {
            self::assertSame('campaign:launch', $exception->requiredScope());
        }
    }

    public function testRateLimitedExposesResetAtAndReplayFlag(): void
    {
        $this->transport->queue(self::json(429, [
            'code' => 'RATE_LIMITED',
            'message' => 'Too many requests',
            'details' => ['resetAt' => '2027-01-01T00:00:10Z'],
        ], ['Idempotent-Replayed' => 'true']));

        try {
            $this->client(['maxRetries' => 0])->get('/me');
            self::fail('Expected RateLimitedException');
        } catch (RateLimitedException $exception) {
            self::assertSame('2027-01-01T00:00:10Z', $exception->resetAt());
            self::assertTrue($exception->idempotentReplayed());
            self::assertSame(10.0, $exception->retryAfterSeconds(1_798_761_600.0));
        }
    }

    public function testRateLimitedFallsBackToHeaderForResetAt(): void
    {
        $this->transport->queue(new Response(429, ['X-RateLimit-Reset' => '2027-01-01T00:00:00Z'], ''));

        try {
            $this->client(['maxRetries' => 0])->get('/me');
            self::fail('Expected RateLimitedException');
        } catch (RateLimitedException $exception) {
            self::assertSame('2027-01-01T00:00:00Z', $exception->resetAt());
        }
    }
}
