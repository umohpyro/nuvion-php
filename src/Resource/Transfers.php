<?php

declare(strict_types=1);

namespace Nuvion\Resource;

use Nuvion\Exception\ApiException;
use Nuvion\Exception\ConnectionException;
use Nuvion\Exception\NuvionException;
use Nuvion\Exception\TransferOutcomeUnknownException;
use Nuvion\Exception\TransferReferenceConflictException;

/**
 * Payments out of, and for reading into, the entity's accounts. `get()` also takes the id of an inflow, such as the
 * `id` in an `inflows.completed` webhook.
 */
final class Transfers extends Resource
{
    /**
     * Sends money: `payment_type` picks the rail (`bank-transfer`, `momo-transfer`, `stablecoin-transfer`,
     * `book-transfer`, `wallet-transfer` for Zelle and Alipay). Sent once and never retried. Prefer `send()`, which finds out what happened when the answer
     * is lost.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function create(array $params): array
    {
        return $this->client->request('POST', '/transfers', [], $params);
    }

    /**
     * Sends money at most once, and finds out what happened when the answer is lost. Prefer it to `create()`.
     *
     * - No answer, a timeout, a 429 or a 5xx: sends again with the same `unique_reference`, up to `$attempts` times
     *   with backoff. Nuvion refuses a second transfer with a reference it has seen, so this cannot pay twice.
     * - A 409 for that reference: returns the transfer that already has it, if its account, amount, currency and
     *   payment type match; otherwise throws `TransferReferenceConflictException`.
     * - Still no answer after the last attempt: looks the reference up, returns the transfer if it exists, and
     *   otherwise throws `TransferOutcomeUnknownException`.
     * - Any other error (a 4xx refusal) is thrown as it came, and nothing was sent.
     *
     * The transfer it returns may be one that already failed: check `status`. Use a new `unique_reference` for each
     * payment and save it before calling.
     *
     * @param array<string, mixed> $params the same as `create()`; `unique_reference` is required
     * @return array<string, mixed>
     */
    public function send(array $params, int $attempts = 3): array
    {
        $reference = $params['unique_reference'] ?? null;
        if (!is_string($reference) || $reference === '') {
            throw new \InvalidArgumentException('unique_reference is required: it is what stops a resend from paying twice.');
        }
        $attempts = max(1, $attempts);

        for ($attempt = 1; ; $attempt++) {
            try {
                return $this->create($params);
            } catch (ApiException | ConnectionException $e) {
                $unknown = $e instanceof ConnectionException || $e->isOutcomeUnknown();
                if (!$unknown && !$e->isDuplicate()) {
                    throw $e;
                }
                if ($unknown && $attempt < $attempts) {
                    $this->client->backoff($attempt);
                    continue;
                }
                try {
                    $found = $this->find($params, $reference);
                } catch (NuvionException $lookup) {
                    throw $unknown ? new TransferOutcomeUnknownException($reference, $lookup) : $e;
                }
                if ($found === null) {
                    throw $unknown ? new TransferOutcomeUnknownException($reference, $e) : $e;
                }
                $same = ($found['payment_type'] ?? $params['payment_type'] ?? null) === ($params['payment_type'] ?? null);
                foreach (['account_id', 'amount', 'currency'] as $field) {
                    if (($found[$field] ?? null) !== ($params[$field] ?? null)) {
                        $same = false;
                    }
                }
                if (!$same) {
                    throw new TransferReferenceConflictException($found);
                }
                return $found;
            }
        }
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>|null the outflow with this reference; an inflow can share it
     */
    private function find(array $params, string $reference): ?array
    {
        $page = $this->list(array_filter(
            ['unique_reference' => $reference, 'limit' => 10, 'entity_id' => $params['entity_id'] ?? null],
            static fn ($v) => $v !== null && $v !== '',
        ));
        foreach (is_array($page['data'] ?? null) ? $page['data'] : [] as $t) {
            if (is_array($t) && ($t['unique_reference'] ?? null) === $reference && ($t['type'] ?? null) !== 'inflow') {
                return $t;
            }
        }
        return null;
    }

    /**
     * @param array<string, mixed> $query entity_id
     * @return array<string, mixed>
     */
    public function get(string $id, array $query = []): array
    {
        return $this->client->request('GET', '/transfers/' . self::id($id), $query);
    }

    /**
     * @param array<string, mixed> $query type (`inflow`, `outflow`), status, account_id, unique_reference, limit,
     *                                    cursor, entity_id
     * @return array<string, mixed>
     */
    public function list(array $query = []): array
    {
        return $this->client->request('GET', '/transfers', $query);
    }

    /**
     * @param array<string, mixed> $query
     * @return \Generator<int, array<string, mixed>>
     */
    public function all(array $query = []): \Generator
    {
        return $this->iterate('/transfers', $query);
    }
}
