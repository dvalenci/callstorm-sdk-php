<?php

declare(strict_types=1);

namespace Callstorm\Tests;

use Callstorm\Client;
use Callstorm\Resource\Agents;
use Callstorm\Tests\Support\SdkTestCase;

/**
 * Route mapping of the agents resource and the session token of the embedded console (CRM widget).
 */
final class AgentsTest extends SdkTestCase
{
    public function testSessionTokenPostsTheLifetimeAndReturnsTheTokenOnce(): void
    {
        $this->transport->queue(self::json(201, ['token' => 'vxa_live_abc', 'agentId' => 'ag-1', 'expiresAt' => '2026-10-06T20:00:00.000Z', 'embedUrl' => 'https://app.voxcore.io/embed/agent']));

        $session = $this->client()->agents()->sessionToken('ag-1', 3600, 'crm-login-42');

        $request = $this->transport->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame(Client::DEFAULT_BASE_URL . '/agents/ag-1/session-token', $request->url);
        self::assertSame(['ttlSec' => 3600], self::decodeBody($request->body));
        self::assertSame('crm-login-42', $request->header('Idempotency-Key'));
        self::assertSame('vxa_live_abc', $session['token']);
        self::assertSame('https://app.voxcore.io/embed/voxcore-agent.js', Agents::loaderUrl($session));
    }

    public function testSessionTokenWithoutLifetimeSendsAnEmptyObject(): void
    {
        $this->transport->queue(self::json(201, ['token' => 'vxa_test_x', 'agentId' => 'ag-1', 'expiresAt' => 'e', 'embedUrl' => 'https://app-dev.voxcore.io/embed/agent']));

        $session = $this->client()->agents()->sessionToken('ag-1');

        self::assertSame([], self::decodeBody($this->transport->lastRequest()->body));
        self::assertSame('https://app-dev.voxcore.io/embed/voxcore-agent.js', Agents::loaderUrl($session));
        self::assertSame('https://app.callstorm.ai/embed/voxcore-agent.js', Agents::loaderUrl([]));
    }

    public function testAgentRoutes(): void
    {
        $this->transport->queue(
            self::json(200, ['items' => [['agentId' => 'ag-1']]]),
            self::json(200, ['agentId' => 'ag-1']),
            self::json(201, ['agentId' => 'ag-2']),
            self::json(200, ['agentId' => 'ag-2', 'extension' => '102']),
            self::json(200, ['agentId' => 'ag-1', 'status' => 'PAUSED', 'pauseReason' => 'SUPERVISOR']),
            self::json(200, ['sipUri' => 'sip:ag-1@sbc.voxcore.io']),
            self::noContent(),
        );
        $agents = $this->client()->agents();

        self::assertSame([['agentId' => 'ag-1']], $agents->list());
        self::assertSame('ag-1', $agents->get('ag-1')['agentId']);
        self::assertSame('ag-2', $agents->create(['name' => 'Ana', 'email' => 'ana@demo.cl'], 'agent-ana')['agentId']);
        self::assertSame('102', $agents->update('ag-2', ['extension' => '102'])['extension']);
        self::assertSame('PAUSED', $agents->setStatus('ag-1', 'PAUSED', 'SUPERVISOR')['status']);
        self::assertSame('sip:ag-1@sbc.voxcore.io', $agents->sipCredentials('ag-1')['sipUri']);
        $agents->delete('ag-2');

        $requests = $this->transport->requests;
        $paths = array_map(static fn ($request): string => $request->method . ' ' . substr($request->url, strlen(Client::DEFAULT_BASE_URL)), $requests);
        self::assertSame([
            'GET /agents',
            'GET /agents/ag-1',
            'POST /agents',
            'PATCH /agents/ag-2',
            'POST /agents/ag-1/status',
            'POST /agents/ag-1/sip-credentials',
            'DELETE /agents/ag-2',
        ], $paths);
        self::assertSame(['status' => 'PAUSED', 'pauseReason' => 'SUPERVISOR'], self::decodeBody($requests[4]->body));
        self::assertSame('agent-ana', $requests[2]->header('Idempotency-Key'));
    }
}
