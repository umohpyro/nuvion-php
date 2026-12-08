<?php

declare(strict_types=1);

namespace Nuvion\Resource;

/** A rate held for a short time (`quote.valid_for` seconds), to pass to a transfer as `fx_quote_id`. */
final class FxQuotes extends Resource
{
    /**
     * @param array<string, mixed> $params from_currency, to_currency, amount_from or amount_to, account_id, entity_id
     * @return array<string, mixed>
     */
    public function create(array $params): array
    {
        return $this->client->request('POST', '/fx-quotes', [], $params);
    }

    /**
     * @param array<string, mixed> $query entity_id
     * @return array<string, mixed>
     */
    public function get(string $id, array $query = []): array
    {
        return $this->client->request('GET', '/fx-quotes/' . self::id($id), $query);
    }
}
