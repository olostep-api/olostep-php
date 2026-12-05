<?php

declare(strict_types=1);

namespace Olostep;

/**
 * A field of a response is missing, null, of the wrong JSON type, or out of range. Client::request() reports it as
 * InvalidResponseException, with this exception as the previous one. The message names the field, never its value.
 *
 * @internal
 */
final class MalformedFieldException extends \UnexpectedValueException
{
    /**
     * @param string $field the path of the field, such as "items[0].url"
     * @param ?string $expected what the field must be, such as "a string"; null when a required field is missing
     */
    public function __construct(public readonly string $field, ?string $expected)
    {
        parent::__construct($expected === null ? "The required response field $field is missing." : "The response field $field is not $expected.");
    }
}
