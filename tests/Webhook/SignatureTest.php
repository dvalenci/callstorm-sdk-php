<?php

declare(strict_types=1);

namespace Callstorm\Tests\Webhook;

use PHPUnit\Framework\TestCase;
use Callstorm\Webhook\Signature;

final class SignatureTest extends TestCase
{
    private const SECRET = 'whsec_test_secret';
    private const BODY = '{"id":"evt-1","type":"call.completed","time":"2026-09-27T14:03:11Z","data":{"callId":"c1"}}';

    public function testValidSignatureWithPrefix(): void
    {
        $header = 'sha256=' . hash_hmac('sha256', self::BODY, self::SECRET);

        self::assertTrue(Signature::verify(self::BODY, $header, self::SECRET));
    }

    public function testValidSignatureWithoutPrefix(): void
    {
        $header = hash_hmac('sha256', self::BODY, self::SECRET);

        self::assertTrue(Signature::verify(self::BODY, $header, self::SECRET));
    }

    public function testUpperCaseHexAndSurroundingWhitespaceAreAccepted(): void
    {
        $header = '  SHA256=' . strtoupper(hash_hmac('sha256', self::BODY, self::SECRET)) . "\n";

        self::assertTrue(Signature::verify(self::BODY, $header, self::SECRET));
    }

    public function testInvalidSignatureIsRejected(): void
    {
        $header = 'sha256=' . hash_hmac('sha256', self::BODY, 'another-secret');

        self::assertFalse(Signature::verify(self::BODY, $header, self::SECRET));
    }

    public function testTamperedBodyIsRejected(): void
    {
        $header = Signature::compute(self::BODY, self::SECRET);

        self::assertFalse(Signature::verify(self::BODY . ' ', $header, self::SECRET));
    }

    public function testMalformedValuesAreRejected(): void
    {
        self::assertFalse(Signature::verify(self::BODY, '', self::SECRET));
        self::assertFalse(Signature::verify(self::BODY, 'sha256=', self::SECRET));
        self::assertFalse(Signature::verify(self::BODY, 'sha256=not-hex', self::SECRET));
        self::assertFalse(Signature::verify(self::BODY, 'md5=' . md5(self::BODY), self::SECRET));
    }

    public function testComputeProducesPrefixedHex(): void
    {
        $computed = Signature::compute(self::BODY, self::SECRET);

        self::assertStringStartsWith('sha256=', $computed);
        self::assertSame(71, strlen($computed));
        self::assertTrue(Signature::verify(self::BODY, $computed, self::SECRET));
    }
}
