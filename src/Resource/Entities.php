<?php

declare(strict_types=1);

namespace Nuvion\Resource;

/** The entity behind the key, and the child entities it created. See the Nuvion reference for the profile fields. */
final class Entities extends Resource
{
    /**
     * The path id picks the entity; no `entity_id` query is needed.
     *
     * @return array<string, mixed>
     */
    public function get(string $id): array
    {
        return $this->client->request('GET', '/entities/' . self::id($id));
    }

    /**
     * @param array<string, mixed> $query name, type, limit, cursor
     * @return array<string, mixed>
     */
    public function list(array $query = []): array
    {
        return $this->client->request('GET', '/entities', $query);
    }

    /**
     * @param array<string, mixed> $query
     * @return \Generator<int, array<string, mixed>>
     */
    public function all(array $query = []): \Generator
    {
        return $this->iterate('/entities', $query);
    }

    /**
     * A child individual entity.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function createIndividual(array $params): array
    {
        return $this->client->request('POST', '/individual-entities', [], $params);
    }

    /**
     * Not yet exercised in the sandbox.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function updateIndividual(string $id, array $params): array
    {
        return $this->client->request('PATCH', '/individual-entities/' . self::id($id), [], $params);
    }

    /**
     * A child business entity.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function createBusiness(array $params): array
    {
        return $this->client->request('POST', '/business-entities', [], $params);
    }

    /**
     * Not yet exercised in the sandbox.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function updateBusiness(string $id, array $params): array
    {
        return $this->client->request('PATCH', '/business-entities/' . self::id($id), [], $params);
    }

    /**
     * What is still missing before an entity can be submitted for review.
     *
     * @return array<string, mixed>
     */
    public function onboardingProgress(string $id): array
    {
        self::id($id);
        return $this->client->request('GET', '/onboarding-progress', ['entity_id' => $id]);
    }

    /**
     * Sends an `incomplete` entity for KYC or KYB review.
     *
     * @return array<string, mixed>
     */
    public function submitForReview(string $id): array
    {
        self::id($id);
        return $this->client->request('POST', '/onboarding-submissions', [], ['entity_id' => $id]);
    }
}
