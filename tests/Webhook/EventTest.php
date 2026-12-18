<?php

declare(strict_types=1);

namespace Callstorm\Tests\Webhook;

use PHPUnit\Framework\TestCase;
use Callstorm\Exception\InvalidSignatureException;
use Callstorm\Exception\CallstormException;
use Callstorm\Webhook\Event;
use Callstorm\Webhook\Signature;

final class EventTest extends TestCase
{
    private const SECRET = 'whsec_test_secret';

    public function testFromRequestVerifiesAndParsesDelivery(): void
    {
        $body = json_encode([
            'id' => 'evt-1',
            'type' => 'call.completed',
            'time' => '2026-09-27T14:03:11Z',
            'data' => ['callId' => 'c1', 'disposition' => 'ANSWERED'],
        ], JSON_THROW_ON_ERROR);

        $event = Event::fromRequest($body, [
            'content-type' => 'application/json',
            'X-VOXCORE-EVENT' => 'call.completed',
            'x-voxcore-delivery' => 'evt-1',
            'X-Voxcore-Signature' => Signature::compute($body, self::SECRET),
        ], self::SECRET);

        self::assertSame('evt-1', $event->id);
        self::assertSame('call.completed', $event->type);
        self::assertSame('2026-09-27T14:03:11Z', $event->time);
        self::assertSame('c1', $event->data['callId']);
        self::assertTrue($event->isCallCompleted());
        self::assertFalse($event->isCampaignStatusChanged());
        self::assertFalse($event->isLeadListProcessed());
        self::assertSame('call.completed', $event->toArray()['type']);
    }

    public function testKnowsTheCallEventsAndAliases(): void
    {
        $transferred = Event::fromArray(['id' => 'evt-3', 'type' => Event::CALL_TRANSFERRED, 'data' => ['callId' => 'c3', 'disposition' => 'TRANSFERRED']]);
        self::assertTrue($transferred->isCallCompleted());
        self::assertFalse($transferred->isCallLive());

        $ringing = Event::fromArray(['id' => 'evt-4', 'type' => Event::CALL_RINGING, 'data' => ['callId' => 'c4', 'state' => 'DIALING']]);
        self::assertTrue($ringing->isCallLive());
        self::assertFalse($ringing->isCallCompleted());
        self::assertSame('DIALING', $ringing->data['state']);

        $answered = Event::fromArray(['id' => 'evt-5', 'type' => Event::CALL_ANSWERED, 'data' => ['callId' => 'c5', 'state' => 'IN_CALL']]);
        self::assertTrue($answered->isCallLive());
    }

    public function testAcceptsPsr7StyleHeaderArrays(): void
    {
        $body = '{"id":"evt-2","type":"lead_list.processed","time":"2026-09-27T14:03:11Z","data":{"leadListId":"ll-1"}}';

        $event = Event::fromRequest($body, [
            'X-Voxcore-Signature' => [Signature::compute($body, self::SECRET)],
        ], self::SECRET);

        self::assertTrue($event->isLeadListProcessed());
        self::assertSame('ll-1', $event->data['leadListId']);
    }

    public function testCampaignAliasesCountAsStatusChanged(): void
    {
        foreach (['campaign.status_changed', 'campaign.started', 'campaign.completed', 'campaign.paused'] as $type) {
            $body = json_encode(['id' => 'e', 'type' => $type, 'data' => ['campaignId' => 'c']], JSON_THROW_ON_ERROR);
            $event = Event::fromRequest($body, ['X-Voxcore-Signature' => Signature::compute($body, self::SECRET)], self::SECRET);

            self::assertTrue($event->isCampaignStatusChanged(), $type);
        }
    }

    public function testFallsBackToHeadersForIdAndType(): void
    {
        $body = '{"data":{"balanceMicros":1}}';

        $event = Event::fromRequest($body, [
            'X-Voxcore-Event' => 'balance.low',
            'X-Voxcore-Delivery' => 'dlv-9',
            'X-Voxcore-Signature' => Signature::compute($body, self::SECRET),
        ], self::SECRET);

        self::assertSame('dlv-9', $event->id);
        self::assertSame('balance.low', $event->type);
        self::assertNull($event->time);
        self::assertTrue($event->isBalanceLow());
    }

    public function testMissingSignatureHeaderIsRejected(): void
    {
        $this->expectException(InvalidSignatureException::class);

        Event::fromRequest('{"type":"call.completed"}', ['Content-Type' => 'application/json'], self::SECRET);
    }

    public function testWrongSignatureIsRejected(): void
    {
        $body = '{"type":"call.completed"}';

        $this->expectException(InvalidSignatureException::class);

        Event::fromRequest($body, ['X-Voxcore-Signature' => Signature::compute($body, 'other')], self::SECRET);
    }

    public function testInvalidJsonIsRejectedAfterSignatureCheck(): void
    {
        $body = 'not json';

        $this->expectException(CallstormException::class);
        $this->expectExceptionMessage('not a JSON object');

        Event::fromRequest($body, ['X-Voxcore-Signature' => Signature::compute($body, self::SECRET)], self::SECRET);
    }

    public function testEventWithoutTypeIsRejected(): void
    {
        $body = '{"id":"x","data":{}}';

        $this->expectException(CallstormException::class);

        Event::fromRequest($body, ['X-Voxcore-Signature' => Signature::compute($body, self::SECRET)], self::SECRET);
    }
}
