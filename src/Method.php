<?php

declare(strict_types=1);

namespace Olostep;

/**
 * The HTTP methods that the client sends.
 *
 * @internal
 */
final class Method
{
    /** The HTTP GET method. */
    public const GET = 'GET';
    /** The HTTP POST method. */
    public const POST = 'POST';
    /** The HTTP PATCH method. */
    public const PATCH = 'PATCH';
    /** The HTTP PUT method. */
    public const PUT = 'PUT';
    /** The HTTP DELETE method. */
    public const DELETE = 'DELETE';
    /** The HTTP HEAD method. A HEAD request has no body. */
    public const HEAD = 'HEAD';
    /** The HTTP OPTIONS method. */
    public const OPTIONS = 'OPTIONS';
    /** Every method that Client::raw() accepts. */
    public const ALL = [self::GET, self::POST, self::PATCH, self::PUT, self::DELETE, self::HEAD, self::OPTIONS];
    /** The methods that change data on the server. A transport must never send them twice. */
    public const WRITES = [self::POST, self::PATCH, self::PUT, self::DELETE];
}
