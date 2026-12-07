<?php

declare(strict_types=1);

namespace Nuvion\Transport;

use Nuvion\Exception\ConnectionException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * Sends through any PSR-18 client (Guzzle, Symfony HttpClient, ...), so an app's own proxies, logging and
 * middleware apply. Needs `psr/http-client` and `psr/http-factory`, which the SDK does not require.
 *
 * The PSR-18 client's own timeout and redirect settings apply, not the SDK's `timeout`. Turn redirects off
 * in that client, so the API key is never sent to another host.
 */
final class Psr18Transport implements Transport
{
    public function __construct(
        private readonly ClientInterface $client,
        private readonly RequestFactoryInterface $requestFactory,
        private readonly StreamFactoryInterface $streamFactory,
    ) {
    }

    public function send(string $method, string $url, array $headers, ?string $body, float $timeout): Response
    {
        $request = $this->requestFactory->createRequest($method, $url);
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }
        if ($body !== null) {
            $request = $request->withBody($this->streamFactory->createStream($body));
        }

        try {
            $response = $this->client->sendRequest($request);
        } catch (ClientExceptionInterface $e) {
            // PSR-18 throws only when no response arrived; an HTTP error status comes back as a response.
            throw new ConnectionException('Could not reach Nuvion: ' . $e->getMessage(), 0, $e);
        }

        $out = [];
        foreach ($response->getHeaders() as $name => $values) {
            $out[(string) $name] = implode(', ', $values);
        }
        return new Response($response->getStatusCode(), $out, (string) $response->getBody());
    }
}
