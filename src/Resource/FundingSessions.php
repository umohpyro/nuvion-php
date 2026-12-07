<?php

declare(strict_types=1);

namespace Nuvion\Resource;

/**
 * Collect money into an account: `open-banking` (GBP, EUR; returns a hosted `checkout_url`), `momo`, `interac` and `crypto`.
 * A create is sent once and never retried: if it fails without an answer, list sessions before creating another.
 */
final class FundingSessions extends Resource
{
    /**
     * @param array<string, mixed> $params account_id, amount (integer, smallest unit), funding_type, redirect_url, narration, meta, entity_id
     * @return array<string, mixed>
     */
    public function create(array $params): array
    {
        return $this->client->request('POST', '/funding-sessions', [], $params);
    }

    /**
     * @param array<string, mixed> $query entity_id
     * @return array<string, mixed>
     */
    public function get(string $id, array $query = []): array
    {
        return $this->client->request('GET', '/funding-sessions/' . self::id($id), $query);
    }

    /**
     * @param array<string, mixed> $query limit, cursor, entity_id and the filters Nuvion documents
     * @return array<string, mixed>
     */
    public function list(array $query = []): array
    {
        return $this->client->request('GET', '/funding-sessions', $query);
    }

    /**
     * @param array<string, mixed> $query
     * @return \Generator<int, array<string, mixed>>
     */
    public function all(array $query = []): \Generator
    {
        return $this->iterate('/funding-sessions', $query);
    }

    /**
     * Interac only: tells Nuvion the customer sent the transfer, so the session moves on.
     * Not yet exercised in the sandbox.
     *
     * @param array<string, mixed> $params entity_id
     * @return array<string, mixed>
     */
    public function update(string $id, array $params = []): array
    {
        return $this->client->request('PATCH', '/funding-sessions/' . self::id($id), [], $params);
    }
}
