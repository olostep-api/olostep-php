<?php

declare(strict_types=1);

namespace Olostep;

/**
 * Sends one HTTP request over HTTP/1.1. An implementation must honor the timeout, must not follow redirects, and must
 * never replay a request, also not inside the HTTP library (for example after a 417 answer to "Expect: 100-continue",
 * or after an HTTP/2 stream that the server refused; HTTP/1.1 only avoids the second case). When the URL
 * uses plain HTTP (the client allows that only for loopback IP addresses), it must connect directly, never through a
 * proxy. It must not keep the headers that TransportRequest::headers() returns, because they hold the API key, and it
 * must keep the headers and the bodies out of exception messages and logs. It should throw TransportException when the
 * exchange fails.
 */
interface Transport
{
    /** Sends the request and returns the complete response, also for a status outside 200 to 299. */
    public function send(#[\SensitiveParameter] TransportRequest $request): TransportResponse;
}
