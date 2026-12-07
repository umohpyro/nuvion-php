<?php

declare(strict_types=1);

namespace Nuvion\Tests;

use Nuvion\Exception\SignatureVerificationException;
use Nuvion\Webhook;
use PHPUnit\Framework\TestCase;

final class WebhookTest extends TestCase
{
    private const SECRET = 'nv_wsk_test_secret';
    private const TIMESTAMP = '2026-10-29T09:31:12.129Z';
    private const BODY = '{"event":"inflows.completed","data":{"id":"tx_1","amount":10000}}';
    // Computed with Node's crypto.createHmac, the way better-auth-nuvion verifies it, so both agree.
    private const SIGNATURE = 'e8c0deb17d5ef8f8c59bc1904da323bb9288fa96facd4620b138fb8a4368d66c';

    private static function now(): int
    {
        return (int) strtotime(self::TIMESTAMP);
    }

    public function testAGenuineEventIsDecoded(): void
    {
        $event = Webhook::constructEvent(self::BODY, [
            'X-Nuvion-Event-Timestamp' => self::TIMESTAMP,
            'X-Nuvion-Event-Signature' => [self::SIGNATURE],
        ], self::SECRET, 300, self::now() + 60);

        $this->assertSame('inflows.completed', $event['event']);
        $this->assertSame(10000, $event['data']['amount']);
    }

    public function testAChangedBodyIsRejected(): void
    {
        $this->expectException(SignatureVerificationException::class);
        Webhook::constructEvent(str_replace('10000', '99999', self::BODY), $this->headers(), self::SECRET, 300, self::now());
    }

    public function testTheWholeSecretIsTheKey(): void
    {
        // Dropping the nv_wsk_ prefix is a common mistake: it must not verify.
        $this->assertFalse(Webhook::verify(self::BODY, self::TIMESTAMP, self::SIGNATURE, 'test_secret'));
        $this->assertTrue(Webhook::verify(self::BODY, self::TIMESTAMP, self::SIGNATURE, self::SECRET));
        $this->assertFalse(Webhook::verify(self::BODY, self::TIMESTAMP, self::SIGNATURE, ''));
    }

    public function testAnOldEventIsRejectedUnlessTheCheckIsOff(): void
    {
        $later = self::now() + 301;
        try {
            Webhook::constructEvent(self::BODY, $this->headers(), self::SECRET, 300, $later);
            $this->fail('expected a rejection');
        } catch (SignatureVerificationException $e) {
            $this->assertStringContainsString('outside the allowed window', $e->getMessage());
        }
        $this->assertSame('tx_1', Webhook::constructEvent(self::BODY, $this->headers(), self::SECRET, null, $later)['data']['id']);
    }

    public function testMissingHeadersAreRejected(): void
    {
        $this->expectExceptionMessage('headers are missing');
        Webhook::constructEvent(self::BODY, [], self::SECRET);
    }

    /** @return array<string, string> */
    private function headers(): array
    {
        return ['x-nuvion-event-timestamp' => self::TIMESTAMP, 'x-nuvion-event-signature' => self::SIGNATURE];
    }

    /** #[\SensitiveParameter] exists from PHP 8.2; on 8.1 the attribute is ignored. */
    #[\PHPUnit\Framework\Attributes\RequiresPhp('>= 8.2')]
    public function testTheSecretStaysOutOfStackTraces(): void
    {
        $old = ini_set('zend.exception_ignore_args', '0');
        try {
            Webhook::constructEvent('{}', ['x-nuvion-event-timestamp' => 't', 'x-nuvion-event-signature' => 'bad'], 'nv_wsk_TRACEME');
            $this->fail('accepted a bad signature');
        } catch (SignatureVerificationException $e) {
            $this->assertStringNotContainsString('TRACEME', $e->getTraceAsString());
        } finally {
            ini_set('zend.exception_ignore_args', (string) $old);
        }
    }
}
