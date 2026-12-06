<?php

declare(strict_types=1);

namespace Olostep;

/**
 * The typed view of a response object. Known fields have typed properties. A required field that is missing, a null
 * where the API contract does not allow null, or a field of the wrong JSON type makes the call throw
 * InvalidResponseException, so a malformed response never looks like an empty result. The raw object keeps every
 * field, also unknown fields, explicit nulls, and empty objects. Fields without a typed property are not checked.
 */
abstract class ResourceData
{
    /** @param \stdClass $raw the decoded response object */
    public function __construct(#[\SensitiveParameter] public readonly \stdClass $raw)
    {
    }

    /** True when the response has the top-level field, also when its value is null. */
    public function has(string $name): bool
    {
        return property_exists($this->raw, $name);
    }

    /** The value of a top-level field, or null when the response does not have it. */
    public function field(string $name): mixed
    {
        return $this->raw->{$name} ?? null;
    }
}
