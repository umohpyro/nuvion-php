<?php

declare(strict_types=1);

namespace Nuvion\Resource;

/**
 * Read payments in and out of the entity's accounts. `get()` also takes the id of an inflow, such as the `id` in an
 * `inflows.completed` webhook. Sending transfers is not in this release.
 */
final class Transfers extends Resource
{
    /**
     * @param array<string, mixed> $query entity_id
     * @return array<string, mixed>
     */
    public function get(string $id, array $query = []): array
    {
        return $this->client->request('GET', '/transfers/' . self::id($id), $query);
    }

    /**
     * @param array<string, mixed> $query type (`inflow`, `outflow`), unique_reference, limit, cursor, entity_id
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
