<?php

declare(strict_types=1);

namespace Olostep;

/**
 * The base class of every exception that the SDK throws for a failed request. Invalid arguments throw
 * \InvalidArgumentException before any network I/O.
 */
class SDKException extends \RuntimeException
{
}
