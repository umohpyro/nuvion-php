<?php

declare(strict_types=1);

namespace Nuvion\Transport;

use Nuvion\Exception\ConnectionException;

/** The default transport: PHP streams, so it needs no curl and works on shared hosting. */
final class StreamTransport implements Transport
{
    public function send(string $method, string $url, array $headers, ?string $body, float $timeout): Response
    {
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }
        $context = stream_context_create([
            'http' => [
                'method' => $method,
                'header' => implode("\r\n", $lines),
                'content' => $body ?? '',
                'timeout' => $timeout,
                'ignore_errors' => true, // read 4xx and 5xx bodies instead of failing
                'follow_location' => 0,
            ],
        ]);

        $http_response_header = [];
        $raw = @file_get_contents($url, false, $context);
        if ($raw === false || $http_response_header === []) {
            // No status line: the request may or may not have reached Nuvion.
            throw new ConnectionException('Could not reach Nuvion: ' . (error_get_last()['message'] ?? 'no response'));
        }

        $status = 0;
        $out = [];
        foreach ($http_response_header as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                $status = (int) $m[1]; // a later status line (after a 100 Continue) wins
                $out = [];
            } elseif (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $out[strtolower(trim($name))] = trim($value);
            }
        }

        return new Response($status, $out, $raw);
    }
}
