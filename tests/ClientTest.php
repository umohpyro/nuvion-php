<?php

declare(strict_types=1);

namespace Nuvion\Tests;

use Nuvion\Client;
use Nuvion\Exception\ApiException;
use Nuvion\Exception\ConnectionException;
use PHPUnit\Framework\TestCase;

final class ClientTest extends TestCase
{
    private function client(FakeTransport $t, array $extra = []): Client
    {
        return new Client($extra + [
            'api_key' => 'nv_live_sk_test',
            'environment' => 'sandbox',
            'transport' => $t,
            'retry_delay' => 0,
        ]);
    }

    public function testEnvironmentIsRequired(): void
    {
        $this->expectExceptionMessage('environment is required');
        new Client(['api_key' => 'nv_live_sk_test']);
    }

    public function testPublishableKeyIsRefusedBeforeSending(): void
    {
        $this->expectExceptionMessage('publishable key');
        new Client(['api_key' => 'nv_live_pk_abc', 'environment' => 'sandbox']);
    }

    public function testReadSendsTheKeyEntityAndVersionAndReturnsData(): void
    {
        $t = new FakeTransport([FakeTransport::json(200, ['status' => 'success', 'data' => ['id' => 'fs_1', 'status' => 'settled']])]);
        $out = $this->client($t, ['api_version' => '2026-02-06'])->fundingSessions->get('fs_1', ['entity_id' => 'ent 1']);

        $this->assertSame(['id' => 'fs_1', 'status' => 'settled'], $out);
        $req = $t->sent[0];
        $this->assertSame('GET', $req['method']);
        $this->assertSame('https://api.nuvion.dev/funding-sessions/fs_1?entity_id=ent%201', $req['url']);
        $this->assertSame('Bearer nv_live_sk_test', $req['headers']['Authorization']);
        $this->assertSame('2026-02-06', $req['headers']['X-API-Version']);
        $this->assertNull($req['body']);
    }

    public function testProductionUsesTheProductionHost(): void
    {
        $t = new FakeTransport([FakeTransport::json(200, ['data' => []])]);
        $this->client($t, ['environment' => 'production'])->accounts->get('acc_1');
        $this->assertStringStartsWith('https://api.nuvion.co/accounts/acc_1', $t->sent[0]['url']);
    }

    public function testWriteSendsJsonWithEntityInTheBody(): void
    {
        $t = new FakeTransport([FakeTransport::json(201, ['data' => ['id' => 'fs_2', 'checkout_url' => 'https://pay.example/x']])]);
        $out = $this->client($t)->fundingSessions->create([
            'account_id' => 'acc_1', 'amount' => 10000, 'redirect_url' => 'https://shop.example/back', 'entity_id' => 'ent_1',
        ]);

        $this->assertSame('https://pay.example/x', $out['checkout_url']);
        $this->assertSame('POST', $t->sent[0]['method']);
        $this->assertSame('https://api.nuvion.dev/funding-sessions', $t->sent[0]['url']);
        $this->assertSame('application/json', $t->sent[0]['headers']['Content-Type']);
        $this->assertSame(
            ['account_id' => 'acc_1', 'amount' => 10000, 'redirect_url' => 'https://shop.example/back', 'entity_id' => 'ent_1'],
            json_decode((string) $t->sent[0]['body'], true),
        );
    }

    public function testAFloatAmountIsRefusedBeforeAnythingIsSent(): void
    {
        $t = new FakeTransport();
        try {
            $this->client($t)->fundingSessions->create(['account_id' => 'acc_1', 'amount' => 100.5]);
            $this->fail('expected a refusal');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('amount must be an integer', $e->getMessage());
        }
        $this->assertSame([], $t->sent);
    }

    public function testAnErrorCarriesTypeFieldsAndRequestIdButNotTheKey(): void
    {
        $t = new FakeTransport([FakeTransport::json(422, [
            'status' => 'error',
            'type' => 'error_validation_error',
            'message' => 'Validation failed',
            'validations' => [['redirect_url' => ['type' => 'error_validation_required_field_missing', 'message' => 'redirect_url is required']]],
        ], ['X-Request-Id' => 'req_123'])]);

        try {
            $this->client($t)->fundingSessions->create(['account_id' => 'acc_1', 'amount' => 100]);
            $this->fail('expected an ApiException');
        } catch (ApiException $e) {
            $this->assertSame(422, $e->httpStatus);
            $this->assertSame('error_validation_error', $e->type);
            $this->assertSame('req_123', $e->requestId);
            $this->assertStringContainsString('redirect_url: redirect_url is required', $e->getMessage());
            $this->assertStringNotContainsString('nv_live_sk_test', $e->getMessage());
            $this->assertFalse($e->isDuplicate());
            $this->assertFalse($e->isOutcomeUnknown());
        }
    }

    public function testADuplicateReferenceIsMarked(): void
    {
        $t = new FakeTransport([FakeTransport::json(409, ['type' => 'error_duplicate_resource', 'message' => 'Duplicate'])]);
        try {
            $this->client($t)->webhooks->create(['url' => 'https://shop.example/hook']);
            $this->fail('expected an ApiException');
        } catch (ApiException $e) {
            $this->assertTrue($e->isDuplicate());
        }
    }

    public function testAReadIsRetriedAfterA503AndANetworkFailure(): void
    {
        $t = new FakeTransport([
            FakeTransport::json(503, ['message' => 'busy']),
            new ConnectionException('timed out'),
            FakeTransport::json(200, ['data' => ['id' => 'tx_1']]),
        ]);
        $this->assertSame(['id' => 'tx_1'], $this->client($t)->transfers->get('tx_1'));
        $this->assertCount(3, $t->sent);
    }

    public function testReadRetriesStopAtTheLimit(): void
    {
        $t = new FakeTransport([
            FakeTransport::json(500, ['message' => 'down']),
            FakeTransport::json(500, ['message' => 'down']),
        ]);
        try {
            $this->client($t, ['max_read_retries' => 1])->accounts->list();
            $this->fail('expected an ApiException');
        } catch (ApiException $e) {
            $this->assertTrue($e->isOutcomeUnknown());
        }
        $this->assertCount(2, $t->sent);
    }

    public function testAWriteIsNeverRetried(): void
    {
        $t = new FakeTransport([FakeTransport::json(503, ['message' => 'busy'])]);
        try {
            $this->client($t)->fundingSessions->create(['account_id' => 'acc_1', 'amount' => 100]);
            $this->fail('expected an ApiException');
        } catch (ApiException $e) {
            $this->assertTrue($e->isOutcomeUnknown());
        }
        $this->assertCount(1, $t->sent);

        $t = new FakeTransport([new ConnectionException('timed out')]);
        $this->expectException(ConnectionException::class);
        try {
            $this->client($t)->fundingSessions->create(['account_id' => 'acc_1', 'amount' => 100]);
        } finally {
            $this->assertCount(1, $t->sent);
        }
    }

    public function testAllWalksEveryPageUntilHasNextIsFalse(): void
    {
        $t = new FakeTransport([
            FakeTransport::json(200, ['data' => [
                'data' => [['id' => 'a'], ['id' => 'b']],
                'meta' => ['pagination' => ['has_next' => true, 'next_cursor' => 'cur_2']],
            ]]),
            FakeTransport::json(200, ['data' => [
                'data' => [['id' => 'c']],
                'meta' => ['pagination' => ['has_next' => false, 'next_cursor' => 'ignored']],
            ]]),
        ]);

        $ids = array_column(iterator_to_array($this->client($t)->transfers->all(['type' => 'inflow', 'limit' => 2]), false), 'id');

        $this->assertSame(['a', 'b', 'c'], $ids);
        $this->assertSame('https://api.nuvion.dev/transfers?type=inflow&limit=2', $t->sent[0]['url']);
        $this->assertSame('https://api.nuvion.dev/transfers?type=inflow&limit=2&cursor=cur_2', $t->sent[1]['url']);
    }

    public function testAnEmptyIdIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->client(new FakeTransport())->accountDetails->get('');
    }

    public function testEmptyBodyIsSentAsAnObject(): void
    {
        $t = new FakeTransport([FakeTransport::json(201, ['data' => ['id' => 'fs_3', 'status' => 'processing']])]);
        $this->client($t)->fundingSessions->update('fs_3');
        $this->assertSame('PATCH', $t->sent[0]['method']);
        $this->assertSame('{}', $t->sent[0]['body']);
    }

    public function testWebhookDeleteSendsEntityInTheBody(): void
    {
        $t = new FakeTransport([FakeTransport::json(200, ['data' => []]), FakeTransport::json(200, ['data' => []])]);
        $c = $this->client($t);
        $c->webhooks->delete('wh_1');
        $c->webhooks->delete('wh_1', ['entity_id' => 'ent_1']);
        $this->assertNull($t->sent[0]['body']);
        $this->assertSame('https://api.nuvion.dev/entity-webhooks/wh_1', $t->sent[1]['url']);
        $this->assertSame('{"entity_id":"ent_1"}', $t->sent[1]['body']);
    }

    public function testTheKeyStaysOutOfDumps(): void
    {
        $c = new Client(['api_key' => 'nv_live_sk_DUMPME', 'environment' => 'sandbox']);
        $this->assertStringNotContainsString('DUMPME', print_r($c, true));
        ob_start();
        var_dump($c);
        $this->assertStringNotContainsString('DUMPME', (string) ob_get_clean());
        $this->assertStringNotContainsString('DUMPME', print_r((array) $c, true));
        $this->assertStringNotContainsString('DUMPME', (string) @var_export($c, true));
        $this->expectException(\LogicException::class);
        serialize($c);
    }

    public function testLineBreaksInTheKeyOrVersionAreRefused(): void
    {
        foreach ([['api_key' => "nv_live_sk_x\r\nX-Evil: 1"], ['api_key' => 'nv_live_sk_x', 'api_version' => "2026-02-06\r\nX-Evil: 1"]] as $bad) {
            try {
                new Client($bad + ['environment' => 'sandbox']);
                $this->fail('accepted ' . json_encode($bad));
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testEachStatusGetsItsOwnErrorType(): void
    {
        $cases = [
            401 => \Nuvion\Exception\AuthenticationException::class,
            403 => \Nuvion\Exception\PermissionException::class,
            404 => \Nuvion\Exception\NotFoundException::class,
            409 => \Nuvion\Exception\DuplicateException::class,
            400 => \Nuvion\Exception\InvalidRequestException::class,
            422 => \Nuvion\Exception\InvalidRequestException::class,
            429 => \Nuvion\Exception\RateLimitException::class,
            503 => \Nuvion\Exception\ServerException::class,
            418 => ApiException::class,
        ];
        foreach ($cases as $status => $class) {
            // POST, so nothing is retried and one queued answer is enough.
            $t = new FakeTransport([FakeTransport::json($status, ['type' => 'error_x', 'message' => 'no'])]);
            try {
                $this->client($t)->accountDetails->create(['account_id' => 'acc_1']);
                $this->fail("no error for $status");
            } catch (ApiException $e) {
                $this->assertSame($class, $e::class, "status $status");
                $this->assertSame($status, $e->httpStatus);
            }
        }
    }
}
