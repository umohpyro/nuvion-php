<?php

declare(strict_types=1);

namespace Nuvion\Tests;

use Nuvion\Client;
use Nuvion\Exception\ConnectionException;
use Nuvion\Exception\NotFoundException;
use Nuvion\Transport\Psr18Transport;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

final class Psr18TransportTest extends TestCase
{
    /** @var list<RequestInterface> */
    private array $seen = [];

    /** @param \Closure(RequestInterface): ResponseInterface $answer */
    private function client(\Closure $answer): Client
    {
        $psr = new class ($answer, fn (RequestInterface $r) => $this->seen[] = $r) implements ClientInterface {
            public function __construct(private \Closure $answer, private \Closure $record)
            {
            }

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                ($this->record)($request);
                return ($this->answer)($request);
            }
        };
        $f = new Psr17Factory();
        return new Client([
            'api_key' => 'nv_live_sk_test',
            'environment' => 'sandbox',
            'transport' => new Psr18Transport($psr, $f, $f),
            'retry_delay' => 0,
        ]);
    }

    public function testSendsTheRequestAndReadsTheResponse(): void
    {
        $c = $this->client(fn () => new Response(201, ['X-Request-Id' => 'req_1'], '{"data":{"id":"fs_1"}}'));
        $out = $c->fundingSessions->create(['account_id' => 'acc_1', 'amount' => 100]);

        $this->assertSame(['id' => 'fs_1'], $out);
        $seen = $this->seen[0];
        $this->assertSame('POST', $seen->getMethod());
        $this->assertSame('https://api.nuvion.dev/funding-sessions', (string) $seen->getUri());
        $this->assertSame('Bearer nv_live_sk_test', $seen->getHeaderLine('Authorization'));
        $this->assertSame('{"account_id":"acc_1","amount":100}', (string) $seen->getBody());
    }

    public function testAnErrorStatusBecomesATypedErrorWithTheRequestId(): void
    {
        $c = $this->client(fn () => new Response(404, ['X-Request-Id' => 'req_2'], '{"type":"error_resource_not_found","message":"Not found"}'));
        try {
            $c->transfers->get('tx_1');
            $this->fail('no error');
        } catch (NotFoundException $e) {
            $this->assertSame('req_2', $e->requestId);
        }
    }

    public function testANetworkFailureBecomesAConnectionException(): void
    {
        $c = $this->client(function (RequestInterface $r): ResponseInterface {
            throw new class ('connection refused', $r) extends \RuntimeException implements NetworkExceptionInterface {
                public function __construct(string $m, private RequestInterface $r)
                {
                    parent::__construct($m);
                }

                public function getRequest(): RequestInterface
                {
                    return $this->r;
                }
            };
        });
        $this->expectException(ConnectionException::class);
        $c->accountDetails->create(['account_id' => 'acc_1']);
    }
}
