<?php

declare(strict_types=1);

namespace Olostep;

/** Searches the web, people, or companies. */
final class Searches extends Resource
{
    private const PATH = '/v1/searches';

    /**
     * Runs a search: POST /v1/searches. It is billable.
     *
     * @param ?string $idempotency_key optional Idempotency-Key header value
     * @return APIResponse<SearchData>
     */
    public function create(#[\SensitiveParameter] SearchRequest $request, #[\SensitiveParameter] ?string $idempotency_key = null): APIResponse
    {
        return $this->client->request(Method::POST, self::PATH, SearchData::class, body: $request, headers: self::idempotencyHeaders($idempotency_key));
    }

    /**
     * Reads a search: GET /v1/searches/{id}.
     *
     * @param ?float $timeout seconds for this call; null uses the client's timeout
     * @return APIResponse<SearchData>
     */
    public function get(#[\SensitiveParameter] string $id, ?float $timeout = null): APIResponse
    {
        return $this->client->request(Method::GET, self::PATH . '/' . self::id($id), SearchData::class, timeout: $timeout);
    }
}
