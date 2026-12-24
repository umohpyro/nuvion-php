<?php

declare(strict_types=1);

namespace Nuvion\Resource;

/** Requests for information: what Nuvion needs before it can continue onboarding or a held payment. */
final class Rfis extends Resource
{
    /**
     * @param array<string, mixed> $query entity_id
     * @return array<string, mixed>
     */
    public function get(string $id, array $query = []): array
    {
        return $this->client->request('GET', '/rfis/' . self::id($id), $query);
    }

    /**
     * @param array<string, mixed> $query status, resource_type, resource_id, group_id, limit, cursor, entity_id
     * @return array<string, mixed>
     */
    public function list(array $query = []): array
    {
        return $this->client->request('GET', '/rfis', $query);
    }

    /**
     * @param array<string, mixed> $query
     * @return \Generator<int, array<string, mixed>>
     */
    public function all(array $query = []): \Generator
    {
        return $this->iterate('/rfis', $query);
    }

    /**
     * Answers an `open` request. Upload any files with `documents->upload()` first.
     *
     * @param array<string, mixed> $params information, response_fields or document_ids, or cannot_respond alone; entity_id
     * @return array<string, mixed>
     */
    public function respond(string $id, array $params): array
    {
        return $this->client->request('PATCH', '/rfis/' . self::id($id), [], $params);
    }
}
