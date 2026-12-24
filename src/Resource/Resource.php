<?php

declare(strict_types=1);

namespace Nuvion\Resource;

use Nuvion\Client;

/**
 * Every method returns the response's `data`. A list returns one page: records under `data` and cursors under
 * `meta.pagination`. `all()` walks every page.
 *
 * To act for a direct child entity, pass `entity_id`: in `$query` for reads, in `$params` for writes.
 */
abstract class Resource
{
    public function __construct(protected readonly Client $client)
    {
    }

    protected static function id(string $id): string
    {
        if ($id === '') {
            throw new \InvalidArgumentException('An id is required.');
        }
        return rawurlencode($id);
    }

    /**
     * @param array<string, mixed> $query
     * @return \Generator<int, array<string, mixed>>
     */
    protected function iterate(string $path, array $query): \Generator
    {
        while (true) {
            $page = $this->client->request('GET', $path, $query);
            foreach ($page['data'] ?? $page['cards'] ?? $page['payments'] ?? [] as $record) {
                yield $record;
            }
            $pagination = $page['meta']['pagination'] ?? $page['pagination'] ?? [];
            $next = $pagination['next_cursor'] ?? null;
            // has_next is the authoritative signal; a non-null cursor alone is not.
            if (empty($pagination['has_next']) || !is_string($next) || $next === '') {
                return;
            }
            $query['cursor'] = $next;
        }
    }
}
