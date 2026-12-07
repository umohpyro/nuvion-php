<?php

declare(strict_types=1);

namespace Nuvion\Tests;

use Nuvion\Exception\ConnectionException;
use Nuvion\Transport\StreamTransport;
use PHPUnit\Framework\TestCase;

/** Runs the default transport against PHP's built-in web server. */
final class StreamTransportTest extends TestCase
{
    /** @var resource|null */
    private static $server = null;
    private static int $port = 0;

    public static function setUpBeforeClass(): void
    {
        $probe = stream_socket_server('tcp://127.0.0.1:0');
        self::$port = (int) substr((string) stream_socket_get_name($probe, false), strrpos((string) stream_socket_get_name($probe, false), ':') + 1);
        fclose($probe);

        $cmd = [PHP_BINARY, '-S', '127.0.0.1:' . self::$port, __DIR__ . '/fixtures/echo-server.php'];
        self::$server = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        for ($i = 0; $i < 50; $i++) {
            $s = @fsockopen('127.0.0.1', self::$port);
            if ($s) {
                fclose($s);
                return;
            }
            usleep(100_000);
        }
        self::fail('the test server did not start');
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$server) {
            proc_terminate(self::$server);
        }
    }

    public function testItSendsMethodHeadersAndBodyAndReadsTheReply(): void
    {
        $r = (new StreamTransport())->send('POST', 'http://127.0.0.1:' . self::$port . '/funding-sessions?x=1', [
            'Authorization' => 'Bearer k',
            'Content-Type' => 'application/json',
        ], '{"amount":100}', 5);

        $this->assertSame(201, $r->status);
        $this->assertSame('req_echo', $r->header('X-Request-Id'));
        $echo = json_decode($r->body, true);
        $this->assertSame('POST', $echo['method']);
        $this->assertSame('/funding-sessions?x=1', $echo['uri']);
        $this->assertSame('Bearer k', $echo['auth']);
        $this->assertSame('{"amount":100}', $echo['body']);
    }

    public function testAnErrorStatusStillReturnsItsBody(): void
    {
        $r = (new StreamTransport())->send('GET', 'http://127.0.0.1:' . self::$port . '/fail', [], null, 5);
        $this->assertSame(422, $r->status);
        $this->assertSame('error_validation_error', json_decode($r->body, true)['type']);
    }

    public function testNoServerIsAConnectionError(): void
    {
        $this->expectException(ConnectionException::class);
        (new StreamTransport())->send('GET', 'http://127.0.0.1:1/', [], null, 2);
    }
}
