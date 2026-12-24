<?php

declare(strict_types=1);

namespace Nuvion\Resource;

/** Webhook endpoints of the entity (`/entity-webhooks`) and their delivery logs. To check an incoming event, use `Nuvion\Webhook`. */
final class Webhooks extends Resource
{
    /**
     * @param array<string, mixed> $params url, expires_in, enabled_events, entity_id
     * @return array<string, mixed>
     */
    public function create(array $params): array
    {
        return $this->client->request('POST', '/entity-webhooks', [], $params);
    }

    /**
     * @param array<string, mixed> $query entity_id
     * @return array<string, mixed>
     */
    public function get(string $id, array $query = []): array
    {
        return $this->client->request('GET', '/entity-webhooks/' . self::id($id), $query);
    }

    /**
     * @param array<string, mixed> $query limit, cursor, entity_id
     * @return array<string, mixed>
     */
    public function list(array $query = []): array
    {
        return $this->client->request('GET', '/entity-webhooks', $query);
    }

    /**
     * @param array<string, mixed> $query
     * @return \Generator<int, array<string, mixed>>
     */
    public function all(array $query = []): \Generator
    {
        return $this->iterate('/entity-webhooks', $query);
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function update(string $id, array $params): array
    {
        return $this->client->request('PATCH', '/entity-webhooks/' . self::id($id), [], $params);
    }

    /**
     * @param array<string, mixed> $params entity_id
     * @return array<string, mixed>
     */
    public function delete(string $id, array $params = []): array
    {
        // Nuvion reads entity_id from the JSON body on DELETE, not the query string.
        return $this->client->request('DELETE', '/entity-webhooks/' . self::id($id), [], $params === [] ? null : $params);
    }

    /**
     * Delivery attempts, newest first.
     *
     * @param array<string, mixed> $query entity_webhook_id, event_id, created_from, created_to, limit, cursor
     * @return array<string, mixed>
     */
    public function logs(array $query = []): array
    {
        return $this->client->request('GET', '/webhook-logs', $query);
    }

    /**
     * @param array<string, mixed> $query
     * @return \Generator<int, array<string, mixed>>
     */
    public function allLogs(array $query = []): \Generator
    {
        return $this->iterate('/webhook-logs', $query);
    }

    /**
     * One test delivery to an endpoint. The answer is the delivery log.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function test(array $params): array
    {
        return $this->client->request('POST', '/webhook-tests', [], $params);
    }
}
