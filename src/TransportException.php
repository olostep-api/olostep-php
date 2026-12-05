<?php

declare(strict_types=1);

namespace Olostep;

/** The HTTP exchange failed. The server may have received the request, so do not replay it blindly. */
final class TransportException extends SDKException
{
    /** @param ?int $transport_code the cURL error code, such as 28 for a timeout, when there is one */
    public function __construct(public readonly ?int $transport_code = null, ?\Throwable $previous = null)
    {
        parent::__construct('Olostep transport failed; the server may have received the request.', 0, $previous);
    }
}
