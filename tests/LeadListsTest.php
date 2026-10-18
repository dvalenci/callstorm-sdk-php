<?php

declare(strict_types=1);

namespace Callstorm\Tests;

use Callstorm\Client;
use Callstorm\Exception\ProcessingFailedException;
use Callstorm\Exception\TimeoutException;
use Callstorm\Exception\TransportException;
use Callstorm\Http\Response;
use Callstorm\Tests\Support\SdkTestCase;

final class LeadListsTest extends SdkTestCase
{
    private string $file = '';

    protected function setUp(): void
    {
        parent::setUp();
        $base = tempnam(sys_get_temp_dir(), 'vox');
        self::assertNotFalse($base);
        $this->file = $base . '.csv';
        rename($base, $this->file);
        file_put_contents($this->file, "telefono,nombre\n+56912345678,Ana\n");
    }

    protected function tearDown(): void
    {
        if ($this->file !== '' && is_file($this->file)) {
            unlink($this->file);
        }
        parent::tearDown();
    }

    public function testUploadFilePresignsThenPutsToStorage(): void
    {
        $this->transport->queue(
            self::json(200, ['uploadUrl' => 'https://s3.example.com/bucket/leads/abc?sig=1', 'key' => 'leads/abc.csv', 'expiresIn' => 900]),
            new Response(200, [], '')
        );

        $key = $this->client()->leadLists()->uploadFile($this->file);

        self::assertSame('leads/abc.csv', $key);
        self::assertCount(2, $this->transport->requests);

        $presign = $this->transport->requests[0];
        self::assertSame('POST', $presign->method);
        self::assertSame(Client::DEFAULT_BASE_URL . '/files/presign', $presign->url);
        self::assertSame(self::API_KEY, $presign->header('X-Api-Key'));
        self::assertSame([
            'kind' => 'leads',
            'fileName' => basename($this->file),
            'contentType' => 'text/csv',
            'size' => filesize($this->file),
        ], self::decodeBody($presign->body));

        $upload = $this->transport->requests[1];
        self::assertSame('PUT', $upload->method);
        self::assertSame('https://s3.example.com/bucket/leads/abc?sig=1', $upload->url);
        self::assertSame('text/csv', $upload->header('Content-Type'));
        self::assertNull($upload->header('X-Api-Key'));
        self::assertNull($upload->header('Authorization'));
        self::assertSame(file_get_contents($this->file), $upload->body);
    }

    public function testUploadFileHonoursMethodAndHeadersFromPresign(): void
    {
        $this->transport->queue(
            self::json(200, [
                'uploadUrl' => 'https://s3.example.com/x',
                'key' => 'leads/x.xlsx',
                'method' => 'put',
                'headers' => ['Content-Type' => 'application/octet-stream', 'x-amz-meta-kind' => 'leads'],
            ]),
            new Response(204, [], '')
        );

        $key = $this->client()->leadLists()->uploadFile($this->file, 'deudores.xlsx');

        self::assertSame('leads/x.xlsx', $key);
        $presign = self::decodeBody($this->transport->requests[0]->body);
        self::assertSame('deudores.xlsx', $presign['fileName']);
        self::assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $presign['contentType']);

        $upload = $this->transport->requests[1];
        self::assertSame('PUT', $upload->method);
        self::assertSame('application/octet-stream', $upload->header('Content-Type'));
        self::assertSame('leads', $upload->header('x-amz-meta-kind'));
    }

    public function testUploadFailureRaisesTransportException(): void
    {
        $this->transport->queue(
            self::json(200, ['uploadUrl' => 'https://s3.example.com/x', 'key' => 'k']),
            new Response(403, [], '<Error>AccessDenied</Error>')
        );

        $this->expectException(TransportException::class);

        $this->client()->leadLists()->uploadFile($this->file);
    }

    public function testCreateFromFileUploadsThenCreatesTheList(): void
    {
        $this->transport->queue(
            self::json(200, ['uploadUrl' => 'https://s3.example.com/x', 'key' => 'leads/k.csv']),
            new Response(200, [], ''),
            self::json(201, ['leadListId' => 'll-1', 'status' => 'PROCESSING'])
        );

        $list = $this->client()->leadLists()->createFromFile($this->file, [
            'name' => 'Deudores',
            'country' => 'CL',
            'columnMapping' => ['telefono' => 'phone', 'nombre' => 'nombre'],
        ], 'idem-1');

        self::assertSame('ll-1', $list['leadListId']);
        $create = $this->transport->requests[2];
        self::assertSame(Client::DEFAULT_BASE_URL . '/lead-lists', $create->url);
        self::assertSame('idem-1', $create->header('Idempotency-Key'));
        self::assertSame([
            'name' => 'Deudores',
            'country' => 'CL',
            'columnMapping' => ['telefono' => 'phone', 'nombre' => 'nombre'],
            'sourceFileKey' => 'leads/k.csv',
            'consent' => true,
        ], self::decodeBody($create->body));
    }

    public function testWaitUntilReadyPollsUntilReady(): void
    {
        $this->transport->queue(
            self::json(200, ['leadListId' => 'll-1', 'status' => 'PROCESSING', 'progressPct' => 10]),
            self::json(200, ['leadListId' => 'll-1', 'status' => 'PROCESSING', 'progressPct' => 70]),
            self::json(200, ['leadListId' => 'll-1', 'status' => 'READY', 'validRows' => 10])
        );

        $list = $this->client()->leadLists()->waitUntilReady('ll-1', 300, 3);

        self::assertSame('READY', $list['status']);
        self::assertCount(3, $this->transport->requests);
        self::assertSame([3.0, 3.0], $this->sleeps);
        self::assertSame(Client::DEFAULT_BASE_URL . '/lead-lists/ll-1', $this->transport->lastRequest()->url);
    }

    public function testWaitUntilReadyThrowsOnError(): void
    {
        $this->transport->queue(self::json(200, ['leadListId' => 'll-1', 'status' => 'ERROR']));

        try {
            $this->client()->leadLists()->waitUntilReady('ll-1');
            self::fail('Expected ProcessingFailedException');
        } catch (ProcessingFailedException $exception) {
            self::assertSame('ERROR', $exception->resource()['status']);
        }
    }

    public function testWaitUntilReadyTimesOut(): void
    {
        $processing = self::json(200, ['leadListId' => 'll-1', 'status' => 'PROCESSING']);
        $this->transport->queue($processing, $processing, $processing, $processing);

        try {
            $this->client()->leadLists()->waitUntilReady('ll-1', 5, 2);
            self::fail('Expected TimeoutException');
        } catch (TimeoutException $exception) {
            self::assertSame('PROCESSING', $exception->resource()['status']);
        }

        // t=0 poll, sleep 2, t=2 poll, sleep 2, t=4 poll, sleep 2, t=6 >= deadline(5) -> timeout
        self::assertCount(4, $this->transport->requests);
        self::assertSame([2.0, 2.0, 2.0], $this->sleeps);
    }
}
