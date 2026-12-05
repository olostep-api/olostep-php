<?php

declare(strict_types=1);

namespace Olostep;

/**
 * One HTTP request for a Transport. headers() builds the headers, with the Authorization header, on each call, and
 * body() returns the JSON body. The API key and the body stay inside closures, so var_export(), print_r(), var_dump(),
 * and json_encode() of a request never show them, and serialize() throws. A transport that keeps a request object
 * therefore keeps no readable copy of the key or the body.
 */
final class TransportRequest implements \JsonSerializable
{
    private readonly Payload $body;

    /**
     * @param string $method an uppercase HTTP method
     * @param string $url the absolute URL, with the query string
     * @param \Closure(): array<string,string> $headers returns the request headers
     * @param ?string $body the JSON body, or null for no body
     * @param float $timeout the time limit of the whole exchange, in seconds
     */
    public function __construct(
        public readonly string $method,
        public readonly string $url,
        private readonly \Closure $headers,
        #[\SensitiveParameter] ?string $body,
        public readonly float $timeout,
    ) {
        $this->body = new Payload($body);
    }

    /** @return array<string,string> the request headers, with the API key; use them for one send and do not keep them */
    public function headers(): array
    {
        return ($this->headers)();
    }

    /** The JSON body, or null for a request without a body. */
    public function body(): ?string
    {
        $body = $this->body->get();
        return is_string($body) ? $body : null;
    }

    /**
     * @return array<string,mixed> the request for var_dump() and print_r(), with the headers, the body, and the query
     *     string redacted
     */
    public function __debugInfo(): array
    {
        return ['method' => $this->method, 'url' => $this->urlWithoutQuery(), 'headers' => '[REDACTED]', 'body' => '[REDACTED]', 'timeout' => $this->timeout];
    }

    /**
     * @return array<string,mixed> the method, the URL without its query string, and the timeout for json_encode(),
     *     without headers or body
     */
    public function jsonSerialize(): array
    {
        return ['method' => $this->method, 'url' => $this->urlWithoutQuery(), 'timeout' => $this->timeout];
    }

    /** The URL up to "?", then "?[REDACTED]" when it has a query string, which can hold IDs and search text. */
    private function urlWithoutQuery(): string
    {
        $query_start = strpos($this->url, '?');
        return $query_start === false ? $this->url : substr($this->url, 0, $query_start) . '?[REDACTED]';
    }

    /** @return never */
    public function __serialize(): array
    {
        throw new \LogicException('A transport request holds an API key and cannot be serialized.');
    }

    /** @param array<string,mixed> $data */
    public function __unserialize(array $data): void
    {
        throw new \LogicException('A transport request cannot be unserialized.');
    }
}
