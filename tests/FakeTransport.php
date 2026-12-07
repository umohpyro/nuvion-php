<?php

declare(strict_types=1);

namespace Nuvion\Tests;

use Nuvion\Transport\Response;
use Nuvion\Transport\Transport;

/** Answers from a queue and records every request. A queued Throwable is thrown instead of answering. */
final class FakeTransport implements Transport
{
    /** @var list<array{method: string, url: string, headers: array<string, string>, body: ?string}> */
    public array $sent = [];

    /** @param list<Response|\Throwable> $queue */
    public function __construct(private array $queue = [])
    {
    }

    /** @param array<string, mixed> $json */
    public static function json(int $status, array $json, array $headers = []): Response
    {
        return new Response($status, $headers, (string) json_encode($json));
    }

    public function send(string $method, string $url, array $headers, ?string $body, float $timeout): Response
    {
        $this->sent[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];
        $next = array_shift($this->queue) ?? throw new \LogicException('No response queued for ' . $method . ' ' . $url);
        if ($next instanceof \Throwable) {
            throw $next;
        }
        return $next;
    }
}
