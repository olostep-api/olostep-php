<?php

declare(strict_types=1);

namespace Olostep;

/**
 * The response body is larger than the limit of the default CurlTransport. The transport stopped reading at the limit,
 * so the exception holds no body. The server received the request and may have run it, also when status is 2xx.
 */
final class ResponseTooLargeException extends SDKException
{
    /**
     * @param int $status the HTTP status of the response
     * @param int $limit the size limit, in bytes
     */
    public function __construct(public readonly int $status, public readonly int $limit)
    {
        parent::__construct("Olostep response body is larger than the limit of {$limit} bytes (HTTP {$status}).");
    }
}
