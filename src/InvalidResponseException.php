<?php

declare(strict_types=1);

namespace Olostep;

/**
 * A successful response does not have the shape of the API contract. The request may have created billable work, so
 * rawBody() returns the body, for example to read an ID. getPrevious() tells why: a \JsonException when the body is
 * not JSON, an exception whose message names the field when one field is missing, null, of the wrong type, or out of
 * range, and nothing when the body is JSON but not an object. Dumps, JSON, and serialize() of the exception redact the
 * body.
 */
final class InvalidResponseException extends SDKException
{
    private readonly Payload $raw_body;

    /** @param array<string,list<string>> $headers lowercase names */
    public function __construct(
        public readonly int $status,
        public readonly array $headers,
        #[\SensitiveParameter] string $raw_body,
        ?\Throwable $previous = null,
    ) {
        parent::__construct('Olostep returned an unexpected response representation.', 0, $previous);
        $this->raw_body = new Payload($raw_body);
    }

    /** The body as the server sent it. */
    public function rawBody(): string
    {
        return $this->raw_body->text();
    }
}
