<?php

declare(strict_types=1);

namespace Nuvion\Resource;

/** Every business category, in one answer (about 80 KB), so cache it. */
final class BusinessCategories extends Resource
{
    /**
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public function list(array $query = []): array
    {
        return $this->client->request('GET', '/business-categories', $query);
    }
}
