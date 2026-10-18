<?php

declare(strict_types=1);

namespace Callstorm\Tests;

use InvalidArgumentException;
use Callstorm\Client;
use Callstorm\Exception\CallstormException;
use Callstorm\Http\Response;
use Callstorm\Tests\Support\SdkTestCase;

final class ClientTest extends SdkTestCase
{
    public function testSendsApiKeyAcceptAndUserAgentHeaders(): void
    {
        $this->transport->queue(self::json(200, ['user' => ['id' => 'u1'], 'account' => ['id' => 'a1']]));

        $me = $this->client()->me();

        $request = $this->transport->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame(Client::DEFAULT_BASE_URL . '/me', $request->url);
        self::assertSame(self::API_KEY, $request->header('X-Api-Key'));
        self::assertNull($request->header('Authorization'));
        self::assertSame('application/json', $request->header('Accept'));
        self::assertStringStartsWith('callstorm-php/' . Client::VERSION, (string) $request->header('User-Agent'));
        self::assertNull($request->body);
        self::assertSame('u1', $me['user']['id']);
    }

    public function testBearerAuthenticationAndCustomBaseUrl(): void
    {
        $this->transport->queue(self::json(200, []));

        $client = $this->client([
            'useBearer' => true,
            'baseUrl' => 'https://api-dev.voxcore.io/v1/ext/',
            'userAgent' => 'my-crm/2.0',
        ]);
        $client->dashboard();

        $request = $this->transport->lastRequest();
        self::assertSame('https://api-dev.voxcore.io/v1/ext/dashboard', $request->url);
        self::assertSame('Bearer ' . self::API_KEY, $request->header('Authorization'));
        self::assertNull($request->header('X-Api-Key'));
        self::assertSame('my-crm/2.0', $request->header('User-Agent'));
    }

    public function testEncodesQueryParametersSkippingNullsAndEncodingReservedCharacters(): void
    {
        $this->transport->queue(self::json(200, ['items' => []]));

        $this->client()->get('/calls', [
            'campaignId' => 'cmp 1',
            'phone' => '+5491155550000',
            'from' => null,
            'limit' => 50,
            'archived' => false,
            'sort' => 'startedAt:desc',
        ]);

        $url = $this->transport->lastRequest()->url;
        self::assertSame(
            Client::DEFAULT_BASE_URL . '/calls?campaignId=cmp%201&phone=%2B5491155550000&limit=50&archived=false&sort=startedAt%3Adesc',
            $url
        );
    }

    public function testEncodesJsonBodyWithContentType(): void
    {
        $this->transport->queue(self::json(201, ['campaignId' => 'cmp-1']));

        $result = $this->client()->post('/campaigns', [], ['general' => ['name' => 'Cobranza', 'days' => [1, 2]]]);

        $request = $this->transport->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('application/json', $request->header('Content-Type'));
        self::assertSame('{"general":{"name":"Cobranza","days":[1,2]}}', $request->body);
        self::assertSame(['campaignId' => 'cmp-1'], $result);
    }

    public function testEmptyBodyIsEncodedAsJsonObject(): void
    {
        $this->transport->queue(self::json(200, []));

        $this->client()->post('/campaigns/cmp-1/launch', [], []);

        self::assertSame('{}', $this->transport->lastRequest()->body);
    }

    public function testIdempotencyKeyHeaderIsSentWhenGiven(): void
    {
        $this->transport->queue(self::json(201, ['campaignId' => 'cmp-1'], ['Idempotent-Replayed' => 'true']));

        $client = $this->client();
        $client->post('/campaigns', [], ['general' => []], ['idempotencyKey' => 'crm-batch-1']);

        self::assertSame('crm-batch-1', $this->transport->lastRequest()->header('Idempotency-Key'));
        self::assertTrue($client->wasReplayed());
    }

    public function testIdempotencyKeyIsNotSentByDefault(): void
    {
        $this->transport->queue(self::json(201, []));

        $client = $this->client();
        $client->post('/campaigns', [], ['general' => []]);

        self::assertNull($this->transport->lastRequest()->header('Idempotency-Key'));
        self::assertFalse($client->wasReplayed());
    }

    public function testRejectsInvalidIdempotencyKey(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->client()->post('/campaigns', [], [], ['idempotencyKey' => str_repeat('k', 129)]);
    }

    public function testNoContentResponseDecodesToNull(): void
    {
        $this->transport->queue(self::noContent());

        self::assertNull($this->client()->delete('/campaigns/cmp-1'));
        self::assertSame('DELETE', $this->transport->lastRequest()->method);
    }

    public function testRateLimitHeadersAreExposed(): void
    {
        $this->transport->queue(self::json(200, [], [
            'X-RateLimit-Limit' => '600',
            'X-RateLimit-Remaining' => '599',
            'X-RateLimit-Reset' => '2026-10-03T12:01:00Z',
        ]));

        $client = $this->client();
        self::assertNull($client->rateLimit());

        $client->get('/me');

        self::assertSame(['limit' => 600, 'remaining' => 599, 'resetAt' => '2026-10-03T12:01:00Z'], $client->rateLimit());
    }

    public function testNonJsonBodyRaisesException(): void
    {
        $this->transport->queue(new Response(200, [], '<html>oops</html>'));

        $this->expectException(CallstormException::class);

        $this->client()->get('/me');
    }

    public function testEmptyApiKeyIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Client('   ');
    }
}
