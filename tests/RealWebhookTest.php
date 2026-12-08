<?php

declare(strict_types=1);

namespace Nuvion\Tests;

use Nuvion\Client;
use Nuvion\Exception\SignatureVerificationException;
use Nuvion\Webhook;
use PHPUnit\Framework\TestCase;

/** Real sandbox deliveries, saved byte for byte to a webhook that was then deleted (see the note in the file). */
final class RealWebhookTest extends TestCase
{
    /** @return array{note: string, secret: string, deliveries: list<array{event: string, timestamp: string, signature: string, body: string}>} */
    private static function fixtures(): array
    {
        return json_decode((string) file_get_contents(__DIR__ . '/fixtures/webhooks.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return iterable<string, array{array{event: string, timestamp: string, signature: string, body: string}}> */
    public static function deliveries(): iterable
    {
        foreach (self::fixtures()['deliveries'] as $d) {
            yield $d['event'] => [$d];
        }
    }

    /** @param array{event: string, timestamp: string, signature: string, body: string} $d */
    private static function headers(array $d): array
    {
        return ['X-Nuvion-Event-Timestamp' => $d['timestamp'], 'x-nuvion-event-signature' => [$d['signature']]];
    }

    /** @param array{event: string, timestamp: string, signature: string, body: string} $d */
    private static function at(array $d): int
    {
        return (int) strtotime($d['timestamp']);
    }

    /**
     * @dataProvider deliveries
     * @param array{event: string, timestamp: string, signature: string, body: string} $d
     */
    public function testARealDeliveryVerifies(array $d): void
    {
        $event = Webhook::constructEvent($d['body'], self::headers($d), self::fixtures()['secret'], 300, self::at($d) + 5);
        $this->assertSame($d['event'], $event['event']);
        $this->assertTrue(Webhook::verify($d['body'], $d['timestamp'], $d['signature'], self::fixtures()['secret']));
    }

    public function testAChangedOrReEncodedBodyIsRejected(): void
    {
        $d = null;
        foreach (self::fixtures()['deliveries'] as $x) {
            if ($x['event'] === 'outflows.completed') {
                $d = $x;
            }
        }
        $this->assertNotNull($d);
        $changed = str_replace('"amount":100', '"amount":900', $d['body']);
        $this->assertNotSame($d['body'], $changed);
        foreach ([$changed, json_encode(json_decode($d['body']), JSON_PRETTY_PRINT)] as $body) {
            try {
                Webhook::constructEvent((string) $body, self::headers($d), self::fixtures()['secret'], 300, self::at($d));
                $this->fail('expected SignatureVerificationException');
            } catch (SignatureVerificationException $e) {
                $this->assertStringContainsString('does not match', $e->getMessage());
            }
        }
    }

    public function testRetrieveEventRecordFetchesWhatEachRealEventIsAbout(): void
    {
        $deliveries = self::fixtures()['deliveries'];
        $t = new FakeTransport(array_fill(0, count($deliveries), FakeTransport::json(200, ['data' => ['id' => 'x']])));
        $c = new Client(['api_key' => 'nv_live_sk_test', 'environment' => 'sandbox', 'transport' => $t]);
        $expected = [];
        foreach ($deliveries as $d) {
            $event = json_decode($d['body'], true);
            $c->retrieveEventRecord($event);
            $data = $event['data'];
            $expected[] = match ($d['event']) {
                'accounts.created' => '/accounts/' . $data['account']['id'] . '?entity_id=' . $data['account']['entity_id'],
                'account_details.created' => '/account-details/' . $data['account_details']['id'] . '?entity_id=' . $data['account_details']['entity_id'],
                default => '/transfers/' . $data['id'] . '?entity_id=' . $data['entity_id'],
            };
        }
        $this->assertSame($expected, array_map(static fn ($r) => substr($r['url'], strlen('https://api.nuvion.dev')), $t->sent));
    }
}
