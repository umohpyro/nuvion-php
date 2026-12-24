<?php

declare(strict_types=1);

namespace Nuvion\Resource;

/** KYC documents. The same file for the same entity and `key` returns the existing document. */
final class Documents extends Resource
{
    /**
     * @param array<string, mixed> $params entity_id, key, file (base64), file_back, description, meta, link_to_identity
     * @return array<string, mixed>
     */
    public function upload(array $params): array
    {
        return $this->client->request('POST', '/documents', [], $params);
    }
}
