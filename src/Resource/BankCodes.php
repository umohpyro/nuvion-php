<?php

declare(strict_types=1);

namespace Nuvion\Resource;

/** The banks of a country, with the codes a bank payment detail needs. */
final class BankCodes extends Resource
{
    /**
     * @param string $country ISO 3166 alpha-2, such as `NG`
     * @return array<int|string, mixed> a list of banks
     */
    public function get(string $country): array
    {
        return $this->client->request('GET', '/bank-codes/' . self::id($country));
    }
}
