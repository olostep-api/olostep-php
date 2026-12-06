<?php

declare(strict_types=1);

namespace Olostep;

/**
 * Reads the fields of one JSON object in a response and checks them against the API contract. A required field must be
 * present and not null. An optional field can be absent, and it can be null only where the contract allows null.
 * Integers must be within the range of the contract (at most 2^53 - 1 in size). Each check throws
 * MalformedFieldException.
 *
 * @internal
 */
final class Fields
{
    private const STRING = 'a string';
    private const NUMBER = 'a number';
    private const INTEGER = 'an integer from %d to %d';
    private const BOOLEAN = 'a boolean';
    private const ONLY_TRUE = 'true';
    private const OBJECT = 'an object';
    private const LIST = 'a list';
    private const STRINGS = 'a list of strings';
    private const OBJECTS = 'a list of objects';

    /** @param string $path where the object is in the response, such as "result", for error messages */
    public function __construct(#[\SensitiveParameter] private readonly \stdClass $object, private readonly string $path = '')
    {
    }

    /** The checker of a nested object, such as one row of a list. */
    public function nested(#[\SensitiveParameter] \stdClass $object, string $name): self
    {
        return new self($object, $this->name($name));
    }

    /** A required string. */
    public function requiredString(string $name): string
    {
        $value = $this->required($name);
        if (!is_string($value)) {
            throw $this->malformed($name, self::STRING);
        }
        return $value;
    }

    /** A required string with one fixed value, such as the "object" field that names the type of a response. */
    public function requiredConstant(string $name, string $expected): string
    {
        $value = $this->requiredString($name);
        if ($value !== $expected) {
            throw $this->malformed($name, '"' . $expected . '"');
        }
        return $value;
    }

    /** An optional string; null when it is absent. */
    public function string(string $name, bool $nullable = false): ?string
    {
        $value = $this->optional($name, $nullable, self::STRING);
        if ($value !== null && !is_string($value)) {
            throw $this->malformed($name, self::STRING);
        }
        return $value;
    }

    /** A required number. */
    public function requiredNumber(string $name): int|float
    {
        $value = $this->required($name);
        if (!is_int($value) && !is_float($value)) {
            throw $this->malformed($name, self::NUMBER);
        }
        return $value;
    }

    /** An optional number; null when it is absent. */
    public function number(string $name, bool $nullable = false): int|float|null
    {
        $value = $this->optional($name, $nullable, self::NUMBER);
        if ($value !== null && !is_int($value) && !is_float($value)) {
            throw $this->malformed($name, self::NUMBER);
        }
        return $value;
    }

    /** A required integer from minimum to 2^53 - 1. JSON can write a whole number as 2.0; it becomes the integer 2. */
    public function requiredInteger(string $name, int $minimum = -Validate::MAX_SAFE_INTEGER): int
    {
        $integer = self::whole($this->required($name), $minimum);
        if ($integer === null) {
            throw $this->malformed($name, sprintf(self::INTEGER, $minimum, Validate::MAX_SAFE_INTEGER));
        }
        return $integer;
    }

    /** An optional integer within the safe range; null when it is absent. JSON can write a whole number as 2.0. */
    public function integer(string $name): ?int
    {
        return $this->optionalWhole($name, sprintf(self::INTEGER, -Validate::MAX_SAFE_INTEGER, Validate::MAX_SAFE_INTEGER));
    }

    /** An optional field that the contract allows only as true, such as "success". false and null are errors. */
    public function trueIfPresent(string $name): void
    {
        $value = $this->optional($name, false, self::ONLY_TRUE);
        if ($value !== null && $value !== true) {
            throw $this->malformed($name, self::ONLY_TRUE);
        }
    }

    /** An optional boolean; null when it is absent. */
    public function boolean(string $name): ?bool
    {
        $value = $this->optional($name, false, self::BOOLEAN);
        if ($value !== null && !is_bool($value)) {
            throw $this->malformed($name, self::BOOLEAN);
        }
        return $value;
    }

    /** A required JSON object. */
    public function requiredObject(string $name): \stdClass
    {
        $value = $this->required($name);
        if (!$value instanceof \stdClass) {
            throw $this->malformed($name, self::OBJECT);
        }
        return $value;
    }

    /** An optional JSON object; null when it is absent. */
    public function object(string $name, bool $nullable = false): ?\stdClass
    {
        $value = $this->optional($name, $nullable, self::OBJECT);
        if ($value !== null && !$value instanceof \stdClass) {
            throw $this->malformed($name, self::OBJECT);
        }
        return $value;
    }

    /** @return ?list<mixed> an optional JSON array; null when it is absent */
    public function list(string $name, bool $nullable = false): ?array
    {
        $value = $this->optional($name, $nullable, self::LIST);
        if ($value !== null && (!is_array($value) || !array_is_list($value))) {
            throw $this->malformed($name, self::LIST);
        }
        return $value;
    }

    /** @return list<string> a required list of strings */
    public function requiredStrings(string $name): array
    {
        $rows = self::stringList($this->required($name));
        if ($rows === null) {
            throw $this->malformed($name, self::STRINGS);
        }
        return $rows;
    }

    /** @return ?list<string> an optional list of strings; null when it is absent */
    public function strings(string $name): ?array
    {
        $value = $this->optional($name, false, self::STRINGS);
        if ($value === null) {
            return null;
        }
        $rows = self::stringList($value);
        if ($rows === null) {
            throw $this->malformed($name, self::STRINGS);
        }
        return $rows;
    }

    /** @return list<\stdClass> a required list of objects */
    public function requiredObjects(string $name): array
    {
        $rows = self::objectList($this->required($name));
        if ($rows === null) {
            throw $this->malformed($name, self::OBJECTS);
        }
        return $rows;
    }

    /** @return ?list<\stdClass> an optional list of objects; null when it is absent */
    public function objects(string $name): ?array
    {
        $value = $this->optional($name, false, self::OBJECTS);
        if ($value === null) {
            return null;
        }
        $rows = self::objectList($value);
        if ($rows === null) {
            throw $this->malformed($name, self::OBJECTS);
        }
        return $rows;
    }

    private function optionalWhole(string $name, string $expected): ?int
    {
        $value = $this->optional($name, false, $expected);
        if ($value === null) {
            return null;
        }
        $integer = self::whole($value, -Validate::MAX_SAFE_INTEGER);
        if ($integer === null) {
            throw $this->malformed($name, $expected);
        }
        return $integer;
    }

    private function required(string $name): mixed
    {
        if (!property_exists($this->object, $name)) {
            throw new MalformedFieldException($this->name($name), null);
        }
        return $this->object->{$name};
    }

    private function optional(string $name, bool $nullable, string $expected): mixed
    {
        $value = $this->object->{$name} ?? null;
        if ($value === null && !$nullable && property_exists($this->object, $name)) {
            throw $this->malformed($name, $expected);
        }
        return $value;
    }

    private function malformed(string $name, string $expected): MalformedFieldException
    {
        return new MalformedFieldException($this->name($name), $expected);
    }

    private function name(string $name): string
    {
        return $this->path === '' ? $name : $this->path . '.' . $name;
    }

    /** The value as an integer from minimum to 2^53 - 1, or null. A whole float such as 2.0 counts as an integer. */
    private static function whole(mixed $value, int $minimum): ?int
    {
        if (is_float($value) && is_finite($value) && floor($value) === $value && abs($value) <= Validate::MAX_SAFE_INTEGER) {
            $value = (int) $value;
        }
        if (!is_int($value) || $value < $minimum || $value > Validate::MAX_SAFE_INTEGER) {
            return null;
        }
        return $value;
    }

    /** @return ?list<string> the value, or null when it is not a list of strings */
    private static function stringList(mixed $value): ?array
    {
        if (!is_array($value) || !array_is_list($value)) {
            return null;
        }
        $rows = [];
        foreach ($value as $row) {
            if (!is_string($row)) {
                return null;
            }
            $rows[] = $row;
        }
        return $rows;
    }

    /** @return ?list<\stdClass> the value, or null when it is not a list of objects */
    private static function objectList(mixed $value): ?array
    {
        if (!is_array($value) || !array_is_list($value)) {
            return null;
        }
        $rows = [];
        foreach ($value as $row) {
            if (!$row instanceof \stdClass) {
                return null;
            }
            $rows[] = $row;
        }
        return $rows;
    }
}
