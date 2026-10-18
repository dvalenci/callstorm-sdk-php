<?php

declare(strict_types=1);

namespace Callstorm\Tests;

use Callstorm\Client;
use Callstorm\Paginator;
use Callstorm\Tests\Support\SdkTestCase;

final class PaginatorTest extends SdkTestCase
{
    public function testIteratesItemsAcrossTwoPages(): void
    {
        $this->transport->queue(
            self::json(200, ['items' => [['id' => 1], ['id' => 2]], 'nextCursor' => 'c2']),
            self::json(200, ['items' => [['id' => 3]], 'nextCursor' => null])
        );

        $paginator = $this->client()->calls()->list(campaignId: 'cmp-1', limit: 2);
        $ids = [];
        foreach ($paginator as $item) {
            $ids[] = $item['id'];
        }

        self::assertSame([1, 2, 3], $ids);
        self::assertCount(2, $this->transport->requests);
        self::assertSame(
            Client::DEFAULT_BASE_URL . '/calls?campaignId=cmp-1&limit=2',
            $this->transport->requests[0]->url
        );
        self::assertSame(
            Client::DEFAULT_BASE_URL . '/calls?campaignId=cmp-1&limit=2&cursor=c2',
            $this->transport->requests[1]->url
        );
    }

    public function testPagesYieldsNormalisedPages(): void
    {
        $this->transport->queue(
            self::json(200, ['items' => [['id' => 1]], 'nextCursor' => 'next']),
            self::json(200, ['items' => [['id' => 2]]])
        );

        $pages = iterator_to_array($this->client()->dnc()->list()->pages(), false);

        self::assertCount(2, $pages);
        self::assertSame('next', $pages[0]['nextCursor']);
        self::assertNull($pages[1]['nextCursor']);
        self::assertSame([['id' => 2]], $pages[1]['items']);
    }

    public function testFirstPageMakesASingleRequest(): void
    {
        $this->transport->queue(self::json(200, ['items' => [['id' => 1]], 'nextCursor' => 'more']));

        $page = $this->client()->credits()->ledger(kind: 'CONSUMPTION', limit: 10)->firstPage();

        self::assertSame([['id' => 1]], $page['items']);
        self::assertSame('more', $page['nextCursor']);
        self::assertCount(1, $this->transport->requests);
        self::assertStringContainsString('kind=CONSUMPTION', $this->transport->lastRequest()->url);
        self::assertSame(0, $this->transport->pending());
    }

    public function testAllStopsAtMax(): void
    {
        $this->transport->queue(
            self::json(200, ['items' => [['id' => 1], ['id' => 2]], 'nextCursor' => 'c2']),
            self::json(200, ['items' => [['id' => 3]]])
        );

        $items = (new Paginator($this->client(), '/calls'))->all(2);

        self::assertSame([['id' => 1], ['id' => 2]], $items);
        self::assertCount(1, $this->transport->requests);
    }

    public function testLeadsPaginatorUsesNestedPath(): void
    {
        $this->transport->queue(self::json(200, ['items' => []]));

        $this->client()->leadLists()->leads('ll 1')->firstPage();

        self::assertSame(Client::DEFAULT_BASE_URL . '/lead-lists/ll%201/leads', $this->transport->lastRequest()->url);
    }
}
