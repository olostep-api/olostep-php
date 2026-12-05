<?php

declare(strict_types=1);

namespace Olostep;

/**
 * One HTTP response, read in full. body() returns the body; var_export(), print_r(), var_dump(), and json_encode() of the
 * response redact it, and serialize() throws.
 */
final class TransportResponse implements \JsonSerializable
{
    private readonly Payload $body;

    /**
     * @param int $status the HTTP status
     * @param array<string,list<string>> $headers lowercase names; repeated headers keep every value
     * @param string $body the body as the server sent it; empty for HEAD
     */
    public function __construct(public readonly int $status, public readonly array $headers, #[\SensitiveParameter] string $body)
    {
        $this->body = new Payload($body);
    }

    /** The body as the server sent it; empty for HEAD. */
    public function body(): string
    {
        return $this->body->text();
    }

    /** @return array<string,mixed> the response for var_dump() and print_r(), with the body redacted */
    public function __debugInfo(): array
    {
        return ['status' => $this->status, 'headers' => $this->headers, 'body' => '[REDACTED]'];
    }

    /** @return array<string,mixed> the status and the headers for json_encode(), without the body */
    public function jsonSerialize(): array
    {
        return ['status' => $this->status, 'headers' => $this->headers];
    }

    /** @return never */
    public function __serialize(): array
    {
        throw new \LogicException('A transport response holds a response body and cannot be serialized.');
    }

    /** @param array<string,mixed> $data */
    public function __unserialize(array $data): void
    {
        throw new \LogicException('A transport response cannot be unserialized.');
    }
}
