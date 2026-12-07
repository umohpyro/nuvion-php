<?php

declare(strict_types=1);

namespace Nuvion\Resource;

/**
 * The bank coordinates (or stablecoin wallet address) of an account, for payers to send money to directly.
 * Each account holds one set, bound for good once created.
 */
final class AccountDetails extends Resource
{
    /**
     * @param array<string, mixed> $params account_id, chain (stablecoin accounts), entity_id
     * @return array<string, mixed>
     */
    public function create(array $params): array
    {
        return $this->client->request('POST', '/account-details', [], $params);
    }

    /**
     * @param array<string, mixed> $query entity_id
     * @return array<string, mixed>
     */
    public function get(string $id, array $query = []): array
    {
        return $this->client->request('GET', '/account-details/' . self::id($id), $query);
    }

    /**
     * @param array<string, mixed> $query account_id, limit, cursor, entity_id
     * @return array<string, mixed>
     */
    public function list(array $query = []): array
    {
        return $this->client->request('GET', '/account-details', $query);
    }

    /**
     * @param array<string, mixed> $query
     * @return \Generator<int, array<string, mixed>>
     */
    public function all(array $query = []): \Generator
    {
        return $this->iterate('/account-details', $query);
    }
}
