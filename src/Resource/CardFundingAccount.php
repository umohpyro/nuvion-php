<?php

declare(strict_types=1);

namespace Nuvion\Resource;

/** The account that funds just-in-time card transactions. Beta, sandbox only. Read it with `accounts->get()`. */
final class CardFundingAccount extends Resource
{
    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function create(array $params): array
    {
        return $this->client->request('POST', '/card-funding-account', [], $params);
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function update(string $id, array $params): array
    {
        return $this->client->request('PATCH', '/card-funding-account/' . self::id($id), [], $params);
    }
}
