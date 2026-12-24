<?php

declare(strict_types=1);

namespace Nuvion\Resource;

/** The people and businesses an entity pays. Creating one is not deduplicated by Nuvion, so it is sent once: after a
 * failure with no answer, check the list before creating another. */
final class Counterparties extends Resource
{
    /**
     * @param array<string, mixed> $params type, nickname, profile, entity_id
     * @return array<string, mixed>
     */
    public function create(array $params): array
    {
        return $this->client->request('POST', '/counterparties', [], $params);
    }

    /**
     * @param array<string, mixed> $query entity_id
     * @return array<string, mixed>
     */
    public function get(string $id, array $query = []): array
    {
        return $this->client->request('GET', '/counterparties/' . self::id($id), $query);
    }

    /**
     * @param array<string, mixed> $query limit, cursor, entity_id
     * @return array<string, mixed>
     */
    public function list(array $query = []): array
    {
        return $this->client->request('GET', '/counterparties', $query);
    }

    /**
     * @param array<string, mixed> $query
     * @return \Generator<int, array<string, mixed>>
     */
    public function all(array $query = []): \Generator
    {
        return $this->iterate('/counterparties', $query);
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function update(string $id, array $params): array
    {
        return $this->client->request('PATCH', '/counterparties/' . self::id($id), [], $params);
    }

    /**
     * Cannot be undone through the API. Nuvion still accepts transfers to an inactive counterparty, so check its
     * `status` before you pay it.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function deactivate(string $id, array $params = []): array
    {
        return $this->client->request('POST', '/counterparties/' . self::id($id) . '/deactivate', [], $params === [] ? null : $params);
    }

    /**
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public function paymentDetails(string $id, array $query = []): array
    {
        return $this->client->request('GET', '/counterparties/' . self::id($id) . '/payment-details', $query);
    }

    /**
     * @param array<string, mixed> $query
     * @return \Generator<int, array<string, mixed>>
     */
    public function allPaymentDetails(string $id, array $query = []): \Generator
    {
        return $this->iterate('/counterparties/' . self::id($id) . '/payment-details', $query);
    }
}
