<?php

declare(strict_types=1);

namespace Olostep;

/** The request body cannot be encoded as JSON. Nothing was sent. */
final class RequestEncodingException extends SDKException
{
    /** @param \JsonException $previous the encoding error, without the body in its trace */
    public function __construct(\JsonException $previous)
    {
        parent::__construct('The request body cannot be encoded as JSON.', 0, $previous);
    }
}
