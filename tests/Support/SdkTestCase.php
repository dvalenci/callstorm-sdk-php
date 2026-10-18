<?php

declare(strict_types=1);

namespace Callstorm\Tests\Support;

use PHPUnit\Framework\TestCase;
use Callstorm\Client;
use Callstorm\Http\Response;

/**
 * Base test case wiring a Client to a FakeTransport with a frozen clock and a recording sleeper.
 */
abstract class SdkTestCase extends TestCase
{
    public const API_KEY = 'vx_test_0123456789abcdef';
    public const NOW = 1_800_000_000.0;

    /** @var float[] Seconds passed to the sleeper, in order. */
    protected array $sleeps = [];

    protected float $now = self::NOW;

    protected FakeTransport $transport;

    protected function setUp(): void
    {
        parent::setUp();
        $this->transport = new FakeTransport();
        $this->sleeps = [];
        $this->now = self::NOW;
    }

    /**
     * @param array<string, mixed> $options
     */
    protected function client(array $options = []): Client
    {
        $defaults = [
            'transport' => $this->transport,
            'sleeper' => function (float $seconds): void {
                $this->sleeps[] = $seconds;
                $this->now += $seconds;
            },
            'clock' => fn (): float => $this->now,
        ];

        return new Client(self::API_KEY, $options + $defaults);
    }

    /**
     * @param array<string, mixed>|list<mixed> $body
     * @param array<string, string>            $headers
     */
    protected static function json(int $status, array $body, array $headers = []): Response
    {
        $encoded = $body === [] ? '{}' : json_encode($body, JSON_THROW_ON_ERROR);

        return new Response($status, ['Content-Type' => 'application/json'] + $headers, $encoded);
    }

    protected static function noContent(array $headers = []): Response
    {
        return new Response(204, $headers, '');
    }

    /**
     * @return array<string, mixed>
     */
    protected static function decodeBody(?string $body): array
    {
        if ($body === null || $body === '') {
            return [];
        }

        $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);

        return is_array($decoded) ? $decoded : [];
    }
}
