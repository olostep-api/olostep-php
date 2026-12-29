<?php

declare(strict_types=1);

namespace Olostep;

/** Scrapes one URL. */
final class Scrapes extends Resource
{
    private const PATH = '/v1/scrapes';

    /**
     * Scrapes a URL: POST /v1/scrapes. It is billable.
     *
     * @param ?string $idempotency_key optional Idempotency-Key header value
     * @return APIResponse<ScrapeData>
     */
    public function create(#[\SensitiveParameter] ScrapeRequest $request, #[\SensitiveParameter] ?string $idempotency_key = null): APIResponse
    {
        return $this->client->request(Method::POST, self::PATH, ScrapeData::class, body: $request, headers: self::idempotencyHeaders($idempotency_key));
    }

    /**
     * Reads a scrape: GET /v1/scrapes/{id}.
     *
     * @param ?float $timeout seconds for this call; null uses the client's timeout
     * @return APIResponse<ScrapeData>
     */
    public function get(#[\SensitiveParameter] string $id, ?float $timeout = null): APIResponse
    {
        return $this->client->request(Method::GET, self::PATH . '/' . self::id($id), ScrapeData::class, timeout: $timeout);
    }
}
