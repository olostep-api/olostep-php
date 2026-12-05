<?php

declare(strict_types=1);

namespace Olostep;

/**
 * The default transport. It needs ext-curl. Every request uses HTTP/1.1, so cURL never resends a request on a new
 * HTTP/2 connection after the server refuses a stream. Each request gets a new cURL handle, so cURL never reuses a
 * connection and never retries a request on a reused connection. Writes go out without "Expect: 100-continue", so a 417
 * answer can never make cURL send the body a second time. It reads at most max_response_bytes of a response body.
 */
final class CurlTransport implements Transport
{
    /** The default size limit of one response body, in bytes (32 MiB). */
    public const DEFAULT_MAX_RESPONSE_BYTES = 32 * 1024 * 1024;

    private const MAX_CONNECT_MILLISECONDS = 10_000;
    private const MILLISECONDS_PER_SECOND = 1000;
    /** The first line of a response block, such as "HTTP/1.1 200 OK". */
    private const STATUS_LINE = '~^HTTP/\S+\s+\d+~i';
    /** An empty header turns off the header that cURL adds on its own, such as Expect or a form Content-Type. */
    private const NO_EXPECT = 'Expect:';
    private const NO_CONTENT_TYPE = 'Content-Type:';

    /**
     * @param int $max_response_bytes the size limit of one response body, in bytes; more than zero
     * @throws \InvalidArgumentException when the limit is zero or less
     */
    public function __construct(public readonly int $max_response_bytes = self::DEFAULT_MAX_RESPONSE_BYTES)
    {
        if ($max_response_bytes < 1) {
            throw new \InvalidArgumentException('max_response_bytes must be more than zero.');
        }
    }

    /**
     * Sends the request with cURL. Loopback addresses never go through a proxy.
     *
     * @throws TransportConfigurationException when ext-curl is missing
     * @throws TransportException when the exchange fails or times out
     * @throws ResponseTooLargeException when the body is larger than max_response_bytes
     */
    public function send(#[\SensitiveParameter] TransportRequest $request): TransportResponse
    {
        if (!extension_loaded('curl')) {
            throw new TransportConfigurationException('The default transport requires ext-curl; install it or inject a Transport.');
        }
        $handle = curl_init();
        if ($handle === false) {
            throw new TransportException();
        }
        $response_headers = [];
        $response_body = '';
        $too_large = false;
        $limit = $this->max_response_bytes;
        $options = $this->options($request, $response_headers);
        // The body arrives in chunks. A short count stops the transfer at the limit, so a large body never fills the memory.
        $options[CURLOPT_WRITEFUNCTION] = static function ($handle, string $chunk) use (&$response_body, &$too_large, $limit): int {
            if (strlen($response_body) + strlen($chunk) > $limit) {
                $too_large = true;
                return 0;
            }
            $response_body .= $chunk;
            return strlen($chunk);
        };
        try {
            if (!curl_setopt_array($handle, $options)) {
                throw new TransportException();
            }
            $result = curl_exec($handle);
            $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            if ($too_large) {
                throw new ResponseTooLargeException($status, $limit);
            }
            if ($result === false) {
                throw new TransportException(curl_errno($handle));
            }
            return new TransportResponse($status, $response_headers, $response_body);
        } finally {
            unset($handle);
        }
    }

    /**
     * @param array<string,list<string>> $response_headers filled by the header callback
     * @return array<int,mixed>
     */
    private function options(#[\SensitiveParameter] TransportRequest $request, array &$response_headers): array
    {
        $milliseconds = max(1, (int) ceil($request->timeout * self::MILLISECONDS_PER_SECOND));
        $header_lines = self::headerLines($request->headers());
        $body = $request->body();
        $write = in_array($request->method, Method::WRITES, true);
        if ($write || $body !== null) {
            // cURL adds "Expect: 100-continue" to a large body. A 417 answer then makes cURL send the request again.
            $header_lines[] = self::NO_EXPECT;
        }
        $options = [
            CURLOPT_URL => $request->url,
            CURLOPT_CUSTOMREQUEST => $request->method,
            // HTTP/2 lets cURL send a request again when the server refuses its stream. HTTP/1.1 has no such resend.
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            // Headers go only to the server, never in a proxy CONNECT request, on every libcurl version.
            CURLOPT_HEADEROPT => CURLHEADER_SEPARATE,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_TIMEOUT_MS => $milliseconds,
            CURLOPT_CONNECTTIMEOUT_MS => min($milliseconds, self::MAX_CONNECT_MILLISECONDS),
            CURLOPT_NOSIGNAL => true,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$response_headers): int {
                if (preg_match(self::STATUS_LINE, $line) === 1) {
                    // Keep only the last response block, also after a proxy CONNECT or a 100 Continue.
                    $response_headers = [];
                } elseif (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $response_headers[strtolower(trim($name))][] = trim($value);
                }
                return strlen($line);
            },
        ];
        if ($request->method === Method::HEAD) {
            // A HEAD response has no body, even when it sends a Content-Length.
            $options[CURLOPT_NOBODY] = true;
        }
        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = $body;
        } elseif ($write) {
            // A write without a body still sends "Content-Length: 0", without the form Content-Type that cURL adds.
            $options[CURLOPT_POSTFIELDS] = '';
            $header_lines[] = self::NO_CONTENT_TYPE;
        }
        $options[CURLOPT_HTTPHEADER] = $header_lines;
        if (Origin::isLoopback((string) parse_url($request->url, PHP_URL_HOST))) {
            // Plain HTTP is allowed only on loopback addresses; never send that request, with its API key, to a proxy.
            $options[CURLOPT_PROXY] = '';
            $options[CURLOPT_NOPROXY] = '*';
        }
        return $options;
    }

    /**
     * @param array<string,string> $headers
     * @return list<string>
     */
    private static function headerLines(#[\SensitiveParameter] array $headers): array
    {
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }
        return $lines;
    }
}
