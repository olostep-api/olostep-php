<?php

declare(strict_types=1);

namespace Olostep;

/** Answers a question from web sources. */
final class Answers extends Resource
{
    private const PATH = '/v1/answers';

    /**
     * Asks for an answer: POST /v1/answers. It is billable.
     *
     * @param ?string $idempotency_key optional Idempotency-Key header value
     * @return APIResponse<AnswerData>
     */
    public function create(#[\SensitiveParameter] AnswerRequest $request, #[\SensitiveParameter] ?string $idempotency_key = null): APIResponse
    {
        return $this->client->request(Method::POST, self::PATH, AnswerData::class, body: $request, headers: self::idempotencyHeaders($idempotency_key));
    }

    /**
     * Reads an answer: GET /v1/answers/{id}.
     *
     * @param ?float $timeout seconds for this call; null uses the client's timeout
     * @return APIResponse<AnswerData>
     */
    public function get(#[\SensitiveParameter] string $id, ?float $timeout = null): APIResponse
    {
        return $this->client->request(Method::GET, self::PATH . '/' . self::id($id), AnswerData::class, timeout: $timeout);
    }
}
