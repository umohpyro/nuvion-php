<?php

declare(strict_types=1);

namespace Nuvion;

use Nuvion\Exception\SignatureVerificationException;

/**
 * Checks that a webhook came from Nuvion. Nuvion signs `{timestamp}.{raw body}` with HMAC-SHA256, keyed with the whole
 * webhook secret (including `nv_wsk_`), and sends the lowercase hex digest in `x-nuvion-event-signature`.
 *
 * A valid signature proves who sent the event, not that it is current: fetch the record before acting on it.
 */
final class Webhook
{
    public const DEFAULT_TOLERANCE = 300;

    /**
     * Verifies and decodes an event. Pass the raw body exactly as received (`file_get_contents('php://input')`),
     * never re-encoded JSON.
     *
     * @param array<string, string|string[]> $headers request headers, any letter case
     * @param int|null $toleranceSeconds how old (or how far ahead) the timestamp may be; null skips the check
     * @return array<string, mixed>
     * @throws SignatureVerificationException
     */
    public static function constructEvent(
        string $rawBody,
        array $headers,
        #[\SensitiveParameter] string $secret,
        ?int $toleranceSeconds = self::DEFAULT_TOLERANCE,
        ?int $now = null,
    ): array {
        $headers = array_change_key_case($headers, CASE_LOWER);
        $timestamp = self::first($headers['x-nuvion-event-timestamp'] ?? null);
        $signature = self::first($headers['x-nuvion-event-signature'] ?? null);

        if ($timestamp === null || $signature === null) {
            throw new SignatureVerificationException('The Nuvion signature headers are missing.');
        }
        if (!self::verify($rawBody, $timestamp, $signature, $secret)) {
            throw new SignatureVerificationException('The signature does not match: wrong secret, or the body was changed.');
        }
        if ($toleranceSeconds !== null) {
            $sent = strtotime($timestamp);
            if ($sent === false || abs(($now ?? time()) - $sent) > $toleranceSeconds) {
                throw new SignatureVerificationException('The event timestamp is outside the allowed window.');
            }
        }

        $event = json_decode($rawBody, true);
        if (!is_array($event)) {
            throw new SignatureVerificationException('The signed body is not a JSON object.');
        }
        return $event;
    }

    /** Signature check alone, in constant time. Use the timestamp header value exactly as received. */
    public static function verify(string $rawBody, string $timestamp, string $signature, #[\SensitiveParameter] string $secret): bool
    {
        if ($secret === '') {
            return false;
        }
        $expected = hash_hmac('sha256', $timestamp . '.' . $rawBody, $secret);
        return hash_equals($expected, $signature);
    }

    /** @param string|string[]|null $value */
    private static function first(string|array|null $value): ?string
    {
        if (is_array($value)) {
            $value = $value[0] ?? null;
        }
        return is_string($value) && $value !== '' ? $value : null;
    }
}
