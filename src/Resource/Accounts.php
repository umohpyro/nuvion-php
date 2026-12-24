<?php

declare(strict_types=1);

namespace Nuvion\Resource;

/** The entity's accounts and their balances (`balance.current`, `balance.available`, in the smallest unit). */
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

    /**
     * The answer holds the new account under `account`.
     *
     * @param array<string, mixed> $params type, currency, display_name, entity_id
     * @return array<string, mixed>
     */
    public function create(array $params): array
    {
        return $this->client->request('POST', '/accounts', [], $params);
    }

    /**
     * Nuvion answers with the account as it was before the change: `get()` it to read the new values.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function update(string $id, array $params): array
    {
        return $this->client->request('PATCH', '/accounts/' . self::id($id), [], $params);
    }

    /**
     * One month, or a range within one month. The next page's cursor is `pagination.next_cursor`.
     *
     * @param array<string, mixed> $query year, month, start_date, end_date, limit, cursor, entity_id
     * @return array<string, mixed>
     */
    public function statements(string $id, array $query = []): array
    {
        return $this->client->request('GET', '/accounts/' . self::id($id) . '/statements', $query);
    }

    /**
     * The balance must be zero first; Nuvion answers 500 otherwise. Cards on the account stay active.
     * `entity_id` goes in the body: Nuvion ignores it in the query on a DELETE.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function delete(string $id, array $params = []): array
    {
        return $this->client->request('DELETE', '/accounts/' . self::id($id), [], $params === [] ? null : $params);
    }
}
