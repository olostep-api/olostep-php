<?php

declare(strict_types=1);

namespace Olostep;

/**
 * A successful response: the typed data, the HTTP status, the headers, and the raw body. data() and rawBody() return
 * the payload. var_export(), print_r(), var_dump(), and json_encode() of a response show only the status and the
 * headers, so the payload never reaches a log by accident. serialize() throws LogicException.
 *
 * @template-covariant T
 */
final class APIResponse implements \JsonSerializable
{
    private readonly Payload $data;
    private readonly Payload $raw_body;

    /**
     * @param T $data the typed model, or the decoded JSON for Client::raw()
     * @param int $status the HTTP status, from 200 to 299
     * @param array<string,list<string>> $headers lowercase names; repeated headers keep every value
     * @param string $raw_body the body as the server sent it
     */
    public function __construct(
        #[\SensitiveParameter] mixed $data,
        public readonly int $status,
        public readonly array $headers,
        #[\SensitiveParameter] string $raw_body,
    ) {
        $this->data = new Payload($data);
        $this->raw_body = new Payload($raw_body);
    }

    /** @return T the typed model, or the decoded JSON for Client::raw() */
    public function data(): mixed
    {
        /** @var T $data */
        $data = $this->data->get();
        return $data;
    }

    /** The body as the server sent it. */
    public function rawBody(): string
    {
        return $this->raw_body->text();
    }

    /** The values of one header joined with ", ", or null when the response does not have it. The name is case-insensitive. */
    public function header(string $name): ?string
    {
        $values = $this->headers[strtolower($name)] ?? null;
        return $values === null ? null : implode(', ', $values);
    }

    /** @return array<string,mixed> the response for var_dump() and print_r(), with the payload redacted */
    public function __debugInfo(): array
    {
        return ['status' => $this->status, 'headers' => $this->headers, 'data' => '[REDACTED]', 'raw_body' => '[REDACTED]'];
    }

    /** @return array<string,mixed> the status and the headers for json_encode(), without the payload */
    public function jsonSerialize(): array
    {
        return ['status' => $this->status, 'headers' => $this->headers];
    }

    /**
     * Refuses: a serialized response would keep no payload, so data() would return null after unserialize().
     *
     * @return never
     */
    public function __serialize(): array
    {
        throw new \LogicException('An API response holds a response body and cannot be serialized; store data() or rawBody() instead.');
    }

    /** @param array<string,mixed> $data */
    public function __unserialize(array $data): void
    {
        throw new \LogicException('An API response cannot be unserialized.');
    }
}
