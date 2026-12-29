<?php

declare(strict_types=1);

namespace Olostep;

/** Maps the URLs of a website. */
final class Maps extends Resource
{
    private const PATH = '/v1/maps';

    /**
     * Maps a website: POST /v1/maps. It is billable.
     *
     * @param ?string $idempotency_key optional Idempotency-Key header value
     * @return APIResponse<MapData>
     */
    public function create(#[\SensitiveParameter] MapRequest $request, #[\SensitiveParameter] ?string $idempotency_key = null): APIResponse
    {
        return $this->client->request(Method::POST, self::PATH, MapData::class, body: $request, headers: self::idempotencyHeaders($idempotency_key));
    }

    /**
     * Reads a map: GET /v1/maps/{id}.
     *
     * @param ?float $timeout seconds for this call; null uses the client's timeout
     * @return APIResponse<MapData>
     */
    public function get(#[\SensitiveParameter] string $id, ?float $timeout = null): APIResponse
    {
        return $this->client->request(Method::GET, self::PATH . '/' . self::id($id), MapData::class, timeout: $timeout);
    }
}
