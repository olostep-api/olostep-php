<?php

declare(strict_types=1);

namespace Olostep;

/**
 * Sentinel for request fields that distinguish an omitted key (PHP null) from an explicit JSON null on the wire,
 * such as clearing metadata or a webhook description.
 */
enum Clear implements \JsonSerializable
{
    case Null;

    public function jsonSerialize(): mixed
    {
        return null;
    }
}
