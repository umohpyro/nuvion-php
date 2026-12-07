<?php

declare(strict_types=1);

namespace Nuvion\Transport;

/**
 * Sends one HTTP request. Swap it to use your framework's client (WordPress's HTTP API, Guzzle, Symfony).
 * Throw a ConnectionException when no response arrived.
 */
interface Transport
{
    /** @param array<string, string> $headers */
    public function send(string $method, string $url, array $headers, ?string $body, float $timeout): Response;
}
