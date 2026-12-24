<?php

declare(strict_types=1);

namespace Nuvion\Resource;

/** Disposable and virtual cards. */
final class Cards extends Resource
{
    /**
     * A single-use card. Each call debits a creation fee and is not idempotent: after a failure, `list()` the
     * account's cards before you try again.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function createDisposable(array $params): array
    {
        return $this->client->request('POST', '/disposable-cards', [], $params);
    }

    /**
     * A reusable card. Fee and retry rules as for `createDisposable()`.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function createVirtual(array $params): array
    {
        return $this->client->request('POST', '/virtual-cards', [], $params);
    }

    /**
     * The fee, in the smallest unit, to create a card from this account. `currency` is required.
     *
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public function creationFee(string $id, array $query = []): array
    {
        return $this->client->request('GET', '/card-creation-fee/' . self::id($id), $query);
    }

    /**
     * Newest first, under `cards` with `pagination`.
     *
     * @param array<string, mixed> $query account_id, limit, cursor, entity_id
     * @return array<string, mixed>
     */
    public function list(array $query = []): array
    {
        return $this->client->request('GET', '/cards', $query);
    }

    /**
     * @param array<string, mixed> $query
     * @return \Generator<int, array<string, mixed>>
     */
    public function all(array $query = []): \Generator
    {
        // shortcut: Nuvion's later card pages come back empty, so ask for the most one page holds; more than 100 cards
        // need a filter by account_id until that is fixed.
        return $this->iterate('/cards', $query + ['limit' => 100]);
    }

    /**
     * The answer holds the card `number` and `cvv`: never log or store them.
     *
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public function get(string $id, array $query = []): array
    {
        return $this->client->request('GET', '/card-details/' . self::id($id), $query);
    }

    /**
     * Under `payments` with `pagination`.
     *
     * @param array<string, mixed> $query limit, cursor, entity_id
     * @return array<string, mixed>
     */
    public function transactions(string $id, array $query = []): array
    {
        return $this->client->request('GET', '/card-transactions/' . self::id($id), $query);
    }

    /**
     * @param array<string, mixed> $query
     * @return \Generator<int, array<string, mixed>>
     */
    public function allTransactions(string $id, array $query = []): \Generator
    {
        return $this->iterate('/card-transactions/' . self::id($id), $query);
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function freeze(string $id, array $params = []): array
    {
        return $this->client->request('PATCH', '/card-details/' . self::id($id) . '/freeze', [], $params === [] ? null : $params);
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function unfreeze(string $id, array $params = []): array
    {
        return $this->client->request('PATCH', '/card-details/' . self::id($id) . '/unfreeze', [], $params === [] ? null : $params);
    }

    /**
     * Moves the card to another account (`account_id`) of the same entity.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function reassign(string $id, array $params): array
    {
        return $this->client->request('PATCH', '/cards/' . self::id($id) . '/account', [], $params);
    }

    /**
     * Cannot be undone.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function delete(string $id, array $params = []): array
    {
        return $this->client->request('DELETE', '/card-details/' . self::id($id), [], $params === [] ? null : $params);
    }
}
