<?php

declare(strict_types=1);

namespace Nuvion\Tests;

use Nuvion\Client;
use Nuvion\Exception\ApiException;
use Nuvion\Exception\ConnectionException;
use Nuvion\Exception\TransferOutcomeUnknownException;
use Nuvion\Exception\TransferReferenceConflictException;
use Nuvion\Transport\Response;
use PHPUnit\Framework\TestCase;

final class TransfersSendTest extends TestCase
{
    private const SEND = [
        'account_id' => 'acc_1', 'counterparty_id' => 'cp_1', 'payment_detail_id' => 'pd_1', 'amount' => 100,
        'currency' => 'GBP', 'payment_type' => 'book-transfer', 'narration' => 'rent', 'unique_reference' => 'order-42',
    ];
    private const SENT = [
        'id' => 'tr_1', 'unique_reference' => 'order-42', 'account_id' => 'acc_1', 'amount' => 100, 'currency' => 'GBP',
        'payment_type' => 'book-transfer', 'type' => 'outflow', 'status' => 'pending',
    ];

    /** @param list<Response|\Throwable> $queue */
    private function send(array $queue, array $params = self::SEND, int $attempts = 3, array $extra = []): array
    {
        $this->t = new FakeTransport($queue);
        $client = new Client($extra + ['api_key' => 'nv_live_sk_test', 'environment' => 'sandbox', 'transport' => $this->t, 'retry_delay' => 0]);
        return $client->transfers->send($params, $attempts);
    }

    private FakeTransport $t;

    private static function ok(array $t = self::SENT): Response
    {
        return FakeTransport::json(201, ['data' => $t]);
    }

    private static function err(int $status, ?string $type = null): Response
    {
        return FakeTransport::json($status, ['status' => 'error', 'type' => $type, 'message' => 'no']);
    }

    private static function page(array ...$transfers): Response
    {
        return FakeTransport::json(200, ['data' => ['data' => $transfers, 'meta' => ['pagination' => ['has_next' => false]]]]);
    }

    /** @return list<array{method: string, url: string, headers: array<string, string>, body: ?string}> */
    private function posts(): array
    {
        return array_values(array_filter($this->t->sent, static fn ($r) => $r['method'] === 'POST'));
    }

    public function testCreateIsSentOnceEvenOnA503(): void
    {
        $this->t = new FakeTransport([self::err(503)]);
        $client = new Client(['api_key' => 'nv_live_sk_test', 'environment' => 'sandbox', 'transport' => $this->t, 'retry_delay' => 0]);
        try {
            $client->transfers->create(self::SEND);
            $this->fail('expected ApiException');
        } catch (ApiException $e) {
            $this->assertTrue($e->isOutcomeUnknown());
        }
        $this->assertCount(1, $this->t->sent);
    }

    public function testAPlainSuccessSendsOnce(): void
    {
        $this->assertSame(self::SENT, $this->send([self::ok()]));
        $this->assertCount(1, $this->t->sent);
    }

    public function testALostAnswerIsSentAgainWithTheSameReferenceAndA409ReturnsTheTransferItMade(): void
    {
        $out = $this->send([new ConnectionException('socket hang up'), self::err(409, 'error_duplicate_resource'), self::page(self::SENT)]);
        $this->assertSame(self::SENT, $out);
        $this->assertCount(2, $this->posts());
        foreach ($this->posts() as $p) {
            $this->assertSame('order-42', json_decode((string) $p['body'], true)['unique_reference']);
        }
        $this->assertStringContainsString('unique_reference=order-42', $this->t->sent[2]['url']);
    }

    public function testA5xxThenSuccessSendsTwice(): void
    {
        $this->assertSame(self::SENT, $this->send([self::err(503), self::ok()]));
        $this->assertCount(2, $this->posts());
    }

    public function testNoAnswerOnEveryAttemptLooksTheReferenceUpAndReturnsWhatItFinds(): void
    {
        $out = $this->send([self::err(500), self::err(502), new ConnectionException('slow'), self::page(self::SENT)]);
        $this->assertSame(self::SENT, $out);
        $this->assertCount(3, $this->posts());
    }

    public function testNoAnswerAndNothingFoundIsOutcomeUnknown(): void
    {
        try {
            $this->send([self::err(500), self::err(500), self::page()], attempts: 2);
            $this->fail('expected TransferOutcomeUnknownException');
        } catch (TransferOutcomeUnknownException $e) {
            $this->assertSame('order-42', $e->uniqueReference);
        }
        $this->assertCount(2, $this->posts());
    }

    public function testAFailedLookupAfterNoAnswerIsStillOutcomeUnknown(): void
    {
        $this->expectException(TransferOutcomeUnknownException::class);
        $this->send([self::err(500), new ConnectionException('down')], attempts: 1, extra: ['max_read_retries' => 0]);
    }

    public function testAReferenceUsedForADifferentPaymentIsAConflict(): void
    {
        try {
            $this->send([self::err(409, 'error_duplicate_resource'), self::page(['amount' => 5000] + self::SENT)]);
            $this->fail('expected TransferReferenceConflictException');
        } catch (TransferReferenceConflictException $e) {
            $this->assertSame(5000, $e->transfer['amount']);
        }
        $this->assertCount(1, $this->posts());
    }

    public function testARefusalIsThrownAsItCameWithNoLookup(): void
    {
        try {
            $this->send([self::err(400, 'error_transfer_insufficient_funds')]);
            $this->fail('expected ApiException');
        } catch (ApiException $e) {
            $this->assertSame('error_transfer_insufficient_funds', $e->type);
        }
        $this->assertCount(1, $this->t->sent);
    }

    public function testA409WhoseTransferCannotBeFoundIsThrownAsThe409(): void
    {
        try {
            $this->send([self::err(409, 'error_duplicate_resource'), self::page()]);
            $this->fail('expected ApiException');
        } catch (ApiException $e) {
            $this->assertTrue($e->isDuplicate());
        }
    }

    public function testTheLookupIgnoresAnInflowAndPassesEntityId(): void
    {
        try {
            $this->send([self::err(409), self::page(['type' => 'inflow'] + self::SENT)], ['entity_id' => 'ent_9'] + self::SEND);
            $this->fail('expected ApiException');
        } catch (ApiException $e) {
            $this->assertTrue($e->isDuplicate());
        }
        $this->assertStringContainsString('entity_id=ent_9', $this->t->sent[1]['url']);
    }

    public function testAUniqueReferenceIsRequiredAndAmountsAreCheckedBeforeSending(): void
    {
        foreach ([['unique_reference' => ''] + self::SEND, ['amount' => 1.5] + self::SEND] as $params) {
            try {
                $this->send([self::ok()], $params);
                $this->fail('expected InvalidArgumentException');
            } catch (\InvalidArgumentException) {
            }
            $this->assertSame([], $this->t->sent);
        }
    }
}
