<?php

declare(strict_types=1);

namespace Callstorm\Tests;

use Callstorm\Client;
use Callstorm\Tests\Support\SdkTestCase;

/**
 * Route mapping of the resource classes (method, path, body) against the OpenAPI document.
 */
final class ResourcesTest extends SdkTestCase
{
    public function testCampaignLaunchWithoutStartAtSendsNoBody(): void
    {
        $this->transport->queue(self::json(200, ['campaignId' => 'cmp-1', 'status' => 'RUNNING']));

        $campaign = $this->client()->campaigns()->launch('cmp-1', null, 'launch-1');

        $request = $this->transport->lastRequest();
        self::assertSame('RUNNING', $campaign['status']);
        self::assertSame('POST', $request->method);
        self::assertSame(Client::DEFAULT_BASE_URL . '/campaigns/cmp-1/launch', $request->url);
        self::assertNull($request->body);
        self::assertSame('launch-1', $request->header('Idempotency-Key'));
    }

    public function testCampaignLaunchWithStartAtSendsBody(): void
    {
        $this->transport->queue(self::json(200, ['status' => 'SCHEDULED']));

        $this->client()->campaigns()->launch('cmp-1', '2026-09-28T12:00:00Z');

        self::assertSame(['startAt' => '2026-09-28T12:00:00Z'], self::decodeBody($this->transport->lastRequest()->body));
    }

    public function testCampaignLifecycleActions(): void
    {
        $this->transport->queue(self::json(200, []), self::json(200, []), self::json(200, []), self::json(200, []), self::json(200, []));
        $campaigns = $this->client()->campaigns();

        $campaigns->pause('c');
        $campaigns->resume('c');
        $campaigns->stop('c');
        $campaigns->archive('c');
        $campaigns->duplicate('c');

        $paths = array_map(
            static fn ($request): string => $request->method . ' ' . substr($request->url, strlen(Client::DEFAULT_BASE_URL)),
            $this->transport->requests
        );
        self::assertSame([
            'POST /campaigns/c/pause',
            'POST /campaigns/c/resume',
            'POST /campaigns/c/stop',
            'POST /campaigns/c/archive',
            'POST /campaigns/c/duplicate',
        ], $paths);
    }

    public function testCampaignCrudAndEstimate(): void
    {
        $this->transport->queue(self::json(200, []), self::json(200, []), self::noContent(), self::json(200, ['canLaunch' => true]));
        $campaigns = $this->client()->campaigns();

        $campaigns->get('c 1');
        $campaigns->update('c 1', ['general' => ['name' => 'x']]);
        $campaigns->delete('c 1');
        $estimate = $campaigns->estimate('c 1');

        self::assertTrue($estimate['canLaunch']);
        self::assertSame('GET', $this->transport->requests[0]->method);
        self::assertSame(Client::DEFAULT_BASE_URL . '/campaigns/c%201', $this->transport->requests[0]->url);
        self::assertSame('PUT', $this->transport->requests[1]->method);
        self::assertSame('DELETE', $this->transport->requests[2]->method);
        self::assertSame(Client::DEFAULT_BASE_URL . '/campaigns/c%201/estimate', $this->transport->requests[3]->url);
    }

    public function testCampaignListFilters(): void
    {
        $this->transport->queue(self::json(200, ['items' => []]));

        $this->client()->campaigns()->list(status: 'RUNNING', type: 'VOICEBOT', q: 'cobranza', limit: 20)->firstPage();

        self::assertSame(
            Client::DEFAULT_BASE_URL . '/campaigns?status=RUNNING&type=VOICEBOT&q=cobranza&limit=20',
            $this->transport->lastRequest()->url
        );
    }

    public function testTemplatesUsePatchForUpdates(): void
    {
        $this->transport->queue(self::json(200, [['templateId' => 't1']]), self::json(200, []), self::noContent(), self::json(201, []));
        $templates = $this->client()->templates();

        $list = $templates->list('AI_AGENT');
        $templates->update('t1', ['name' => 'New']);
        $templates->delete('t1');
        $templates->duplicate('t1');

        self::assertSame([['templateId' => 't1']], $list);
        self::assertSame(Client::DEFAULT_BASE_URL . '/templates?type=AI_AGENT', $this->transport->requests[0]->url);
        self::assertSame('PATCH', $this->transport->requests[1]->method);
        self::assertSame('DELETE', $this->transport->requests[2]->method);
        self::assertSame(Client::DEFAULT_BASE_URL . '/templates/t1/duplicate', $this->transport->requests[3]->url);
    }

    public function testDncAddNormalisesEntriesAndRemoveEncodesPhone(): void
    {
        $this->transport->queue(self::json(200, ['added' => 2]), self::noContent());
        $dnc = $this->client()->dnc();

        $result = $dnc->add(['+5491155550000', ['phoneE164' => '+56912345678', 'reason' => 'asked']]);
        $dnc->remove('+5491155550000');

        self::assertSame(2, $result['added']);
        self::assertSame([
            'entries' => [
                ['phoneE164' => '+5491155550000'],
                ['phoneE164' => '+56912345678', 'reason' => 'asked'],
            ],
        ], self::decodeBody($this->transport->requests[0]->body));
        self::assertSame(Client::DEFAULT_BASE_URL . '/dnc/%2B5491155550000', $this->transport->requests[1]->url);
    }

    public function testCallsCreatePostsOneCall(): void
    {
        $this->transport->queue(self::json(202, ['callId' => 'acc-cmpapi1-ld1-1', 'status' => 'queued']));

        $queued = $this->client()->calls()->create('+56912345678', 'tpl-1', ['nombre' => 'Ana'], null, null, 120, 'order-1');

        self::assertSame('queued', $queued['status']);
        $request = $this->transport->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame(Client::DEFAULT_BASE_URL . '/calls', $request->url);
        self::assertSame(
            ['to' => '+56912345678', 'templateId' => 'tpl-1', 'variables' => ['nombre' => 'Ana'], 'maxDurationSec' => 120],
            self::decodeBody($request->body)
        );
        self::assertSame('order-1', $request->header('Idempotency-Key'));
        self::assertContains(\Callstorm\Resource\Webhooks::EVENT_CALL_ANSWERED, \Callstorm\Resource\Webhooks::EVENTS);
    }

    public function testCallsCreateSendsEmptyVariablesAsAnObject(): void
    {
        $this->transport->queue(self::json(202, ['callId' => 'c', 'status' => 'queued']));

        $this->client()->calls()->create('+56912345678', 'tpl-1');

        self::assertSame('{"to":"+56912345678","templateId":"tpl-1","variables":{}}', $this->transport->lastRequest()->body);
    }

    public function testLeadListsAddLeadPostsToTheListLeads(): void
    {
        $this->transport->queue(self::json(201, ['leadId' => 'ld1', 'phoneE164' => '+56912345678', 'campaignIds' => ['cmp-1']]));

        $lead = $this->client()->leadLists()->addLead('ll-1', ['phone' => '912345678', 'variables' => ['nombre' => 'Ana']]);

        self::assertSame(['cmp-1'], $lead['campaignIds']);
        $request = $this->transport->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame(Client::DEFAULT_BASE_URL . '/lead-lists/ll-1/leads', $request->url);
        self::assertSame(['phone' => '912345678', 'variables' => ['nombre' => 'Ana']], self::decodeBody($request->body));
    }

    public function testActionsRoutes(): void
    {
        $this->transport->queue(
            self::json(200, ['allowedHosts' => [], 'secrets' => []]),
            self::json(200, ['allowedHosts' => ['api.example.com'], 'secrets' => []]),
            self::json(200, ['allowedHosts' => ['api.example.com'], 'secrets' => [['name' => 'CRM_TOKEN', 'updatedAt' => 'now']]]),
            self::json(200, ['allowedHosts' => ['api.example.com'], 'secrets' => []])
        );
        $actions = $this->client()->actions();

        $actions->get();
        $actions->setHosts(['api.example.com', '*.crm.example.com']);
        $settings = $actions->setSecret('CRM_TOKEN', 's3cr3t', 'key-1');
        $actions->deleteSecret('CRM_TOKEN');

        self::assertSame('CRM_TOKEN', $settings['secrets'][0]['name']);
        $requests = $this->transport->requests;
        self::assertSame(['GET', 'PUT', 'PUT', 'DELETE'], array_map(static fn ($r): string => $r->method, $requests));
        self::assertSame(Client::DEFAULT_BASE_URL . '/integrations/actions/hosts', $requests[1]->url);
        self::assertSame(['allowedHosts' => ['api.example.com', '*.crm.example.com']], self::decodeBody($requests[1]->body));
        self::assertSame(Client::DEFAULT_BASE_URL . '/integrations/actions/secrets/CRM_TOKEN', $requests[2]->url);
        self::assertSame(['value' => 's3cr3t'], self::decodeBody($requests[2]->body));
        self::assertSame('key-1', $requests[2]->header('Idempotency-Key'));
        self::assertSame(Client::DEFAULT_BASE_URL . '/integrations/actions/secrets/CRM_TOKEN', $requests[3]->url);
    }

    public function testCallsGetUsesCallsPath(): void
    {
        $this->transport->queue(self::json(200, ['callId' => 'call-1', 'recordingUrl' => 'https://signed']));

        $call = $this->client()->calls()->get('call-1');

        self::assertSame('https://signed', $call['recordingUrl']);
        self::assertSame(Client::DEFAULT_BASE_URL . '/calls/call-1', $this->transport->lastRequest()->url);
    }

    public function testAccountRoutes(): void
    {
        $this->transport->queue(
            self::json(200, []),
            self::json(201, []),
            self::json(200, []),
            self::json(200, []),
            self::noContent(),
            self::json(200, ['ok' => true]),
            self::json(200, []),
            self::json(201, []),
            self::json(200, []),
            self::noContent(),
            self::json(200, [])
        );
        $account = $this->client()->account();

        $account->trunks();
        $account->createTrunk(['name' => 't', 'ip' => '1.2.3.4', 'channels' => 10, 'cps' => 2]);
        $account->trunk('trk-1');
        $account->updateTrunk('trk-1', ['name' => 't2']);
        $account->deleteTrunk('trk-1');
        $account->testTrunk('trk-1');
        $account->callerIds();
        $account->createCallerId('+56229876543', 'CL', 'trk-1', 'Main');
        $account->updateCallerId('+56229876543', 'trk-2');
        $account->deleteCallerId('+56229876543');
        $account->cells();

        $paths = array_map(
            static fn ($request): string => $request->method . ' ' . substr($request->url, strlen(Client::DEFAULT_BASE_URL)),
            $this->transport->requests
        );
        self::assertSame([
            'GET /account/trunks',
            'POST /account/trunks',
            'GET /account/trunks/trk-1',
            'PUT /account/trunks/trk-1',
            'DELETE /account/trunks/trk-1',
            'POST /account/trunks/trk-1/test',
            'GET /account/caller-ids',
            'POST /account/caller-ids',
            'PUT /account/caller-ids/%2B56229876543',
            'DELETE /account/caller-ids/%2B56229876543',
            'GET /account/cells',
        ], $paths);
        self::assertSame(
            ['e164' => '+56229876543', 'country' => 'CL', 'trunkId' => 'trk-1', 'label' => 'Main'],
            self::decodeBody($this->transport->requests[7]->body)
        );
        self::assertSame(['trunkId' => 'trk-2'], self::decodeBody($this->transport->requests[8]->body));
    }

    public function testCreditsRoutes(): void
    {
        $this->transport->queue(self::json(200, []), self::json(200, []), self::json(200, []), self::json(200, ['checkoutUrl' => 'https://stripe']));
        $credits = $this->client()->credits();

        $credits->payments();
        $credits->packages();
        $credits->pricing();
        $checkout = $credits->checkout('pkg-1', 'buy-1');

        self::assertSame('https://stripe', $checkout['checkoutUrl']);
        self::assertSame(Client::DEFAULT_BASE_URL . '/credits/payments', $this->transport->requests[0]->url);
        self::assertSame(Client::DEFAULT_BASE_URL . '/credits/packages', $this->transport->requests[1]->url);
        self::assertSame(Client::DEFAULT_BASE_URL . '/pricing', $this->transport->requests[2]->url);
        self::assertSame(Client::DEFAULT_BASE_URL . '/credits/checkout', $this->transport->requests[3]->url);
        self::assertSame(['packageId' => 'pkg-1'], self::decodeBody($this->transport->requests[3]->body));
        self::assertSame('buy-1', $this->transport->requests[3]->header('Idempotency-Key'));
    }

    public function testWebhooksAndApiKeys(): void
    {
        $this->transport->queue(
            self::json(201, ['webhookId' => 'wh-1', 'secret' => 'whsec_x']),
            self::noContent(),
            self::json(200, [['keyId' => 'k1']]),
            self::json(201, ['keyId' => 'k2', 'token' => 'vx_test_new']),
            self::noContent()
        );
        $client = $this->client();

        $webhook = $client->webhooks()->create('https://crm.example.com/hook', ['call.completed', 'lead_list.processed']);
        $client->webhooks()->delete('wh-1');
        $keys = $client->apiKeys()->list();
        $key = $client->apiKeys()->create('CRM', ['campaign:read'], '2027-01-01T00:00:00Z', 1200);
        $client->apiKeys()->delete('k2');

        self::assertSame('whsec_x', $webhook['secret']);
        self::assertSame([['keyId' => 'k1']], $keys);
        self::assertSame('vx_test_new', $key['token']);
        self::assertSame(
            ['url' => 'https://crm.example.com/hook', 'events' => ['call.completed', 'lead_list.processed']],
            self::decodeBody($this->transport->requests[0]->body)
        );
        self::assertSame(Client::DEFAULT_BASE_URL . '/integrations/webhooks/wh-1', $this->transport->requests[1]->url);
        self::assertSame(Client::DEFAULT_BASE_URL . '/account/api-keys', $this->transport->requests[2]->url);
        self::assertSame(
            ['name' => 'CRM', 'scopes' => ['campaign:read'], 'expiresAt' => '2027-01-01T00:00:00Z', 'rateLimitPerMin' => 1200],
            self::decodeBody($this->transport->requests[3]->body)
        );
        self::assertSame('DELETE', $this->transport->requests[4]->method);
        self::assertSame(Client::DEFAULT_BASE_URL . '/account/api-keys/k2', $this->transport->requests[4]->url);
    }
}
