<?php

declare(strict_types=1);

namespace Nuvion\Resource;

/** Where a counterparty is paid: a bank account, a mobile money number, a wallet, or a Nuvion account (book transfer). */
final class PaymentDetails extends Resource
{
    /**
     * @param array<string, mixed> $params payment_method, currency, counterparty_id, entity_id, and the fields of that method
     * @return array<string, mixed>
     */
    public function create(array $params): array
    {
        return $this->client->request('POST', '/payment-details', [], $params);
    }

    /**
     * @param array<string, mixed> $query entity_id
     * @return array<string, mixed>
     */
    public function get(string $id, array $query = []): array
    {
        return $this->client->request('GET', '/payment-details/' . self::id($id), $query);
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function update(string $id, array $params): array
    {
        return $this->client->request('PATCH', '/payment-details/' . self::id($id), [], $params);
    }
}
