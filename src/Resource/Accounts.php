<?php

declare(strict_types=1);

namespace Nuvion\Resource;

/** Read accounts and their balances (`balance.current`, `balance.available`, in the smallest unit). */
final class Accounts extends Resource
{
    /**
     * @param array<string, mixed> $query entity_id
     * @return array<string, mixed>
     */
    public function get(string $id, array $query = []): array
    {
        return $this->client->request('GET', '/accounts/' . self::id($id), $query);
    }

    /**
     * @param array<string, mixed> $query limit, cursor, entity_id
     * @return array<string, mixed>
     */
    public function list(array $query = []): array
    {
        return $this->client->request('GET', '/accounts', $query);
    }

    /**
     * @param array<string, mixed> $query
     * @return \Generator<int, array<string, mixed>>
     */
    public function all(array $query = []): \Generator
    {
        return $this->iterate('/accounts', $query);
    }
}
