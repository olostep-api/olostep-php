<?php

declare(strict_types=1);

namespace Olostep;

/**
 * The API answered with a status outside 200 to 299. The message holds only the HTTP status. apiCode(), rawBody(), and
 * data() return parts of the error body, which can contain sensitive service content; dumps, JSON, and serialize() of
 * the exception redact them.
 */
final class APIException extends SDKException
{
    private readonly Payload $api_code;
    private readonly Payload $raw_body;
    private readonly Payload $data;

    /**
     * @param ?string $api_code the error code from the body, such as "not_found"
     * @param array<string,list<string>> $headers lowercase names
     * @param mixed $data the decoded JSON body, or null when the body is not JSON
     */
    public function __construct(
        public readonly int $status,
        #[\SensitiveParameter] ?string $api_code,
        public readonly array $headers,
        #[\SensitiveParameter] string $raw_body,
        #[\SensitiveParameter] mixed $data,
    ) {
        parent::__construct("Olostep API request failed (HTTP {$status}).");
        $this->api_code = new Payload($api_code);
        $this->raw_body = new Payload($raw_body);
        $this->data = new Payload($data);
    }

    /** The error code from the body, such as "not_found", or null when the body has none. */
    public function apiCode(): ?string
    {
        $code = $this->api_code->get();
        return is_string($code) ? $code : null;
    }

    /** The error body as the server sent it. */
    public function rawBody(): string
    {
        return $this->raw_body->text();
    }

    /** The decoded JSON error body, or null when the body is not JSON. */
    public function data(): mixed
    {
        return $this->data->get();
    }
}
