<?php

declare(strict_types=1);

namespace Olostep;

/**
 * Argument checks that the request and query classes share. Each check throws \InvalidArgumentException.
 *
 * @internal
 */
final class Validate
{
    /** The largest integer that the API accepts: 2^53 - 1. */
    public const MAX_SAFE_INTEGER = 9_007_199_254_740_991;

    private const MAX_METADATA_PAIRS = 50;
    private const MAX_METADATA_KEY_LENGTH = 40;
    private const MAX_METADATA_VALUE_LENGTH = 500;
    private const METADATA_KEY_FORBIDDEN = '/[\[\]]/';
    private const WEBHOOK_ID_PATTERN = '/^webhook_[a-zA-Z0-9_-]+$/';
    private const COUNTRY_CODE_LENGTH = 2;
    private const URL_SCHEMES = ['http', 'https'];

    /**
     * Batch metadata maps string keys to string values: at most 50 keys, keys of at most 40 characters, and values of at
     * most 500 characters. PHP stores a key such as '123' as an integer; it is still sent as the string "123". An update
     * passes count_keys false: it can delete keys, so the client leaves the key count to the API.
     *
     * @param ?array<array-key,mixed> $value
     */
    public static function metadata(#[\SensitiveParameter] ?array $value, bool $count_keys = true): void
    {
        if ($value === null) {
            return;
        }
        if ($count_keys && count($value) > self::MAX_METADATA_PAIRS) {
            throw new \InvalidArgumentException(sprintf('Metadata can have at most %d keys.', self::MAX_METADATA_PAIRS));
        }
        foreach ($value as $key => $item) {
            if (!is_string($item)) {
                throw new \InvalidArgumentException('Metadata values must be strings; an empty string removes a key on update.');
            }
            if (self::characters((string) $key) > self::MAX_METADATA_KEY_LENGTH) {
                throw new \InvalidArgumentException(sprintf('Metadata keys can have at most %d characters.', self::MAX_METADATA_KEY_LENGTH));
            }
            if (self::characters($item) > self::MAX_METADATA_VALUE_LENGTH) {
                throw new \InvalidArgumentException(sprintf('Metadata values can have at most %d characters.', self::MAX_METADATA_VALUE_LENGTH));
            }
        }
    }

    /**
     * Clearable metadata union: an object of scalar values (string, finite number, boolean, or null on updates),
     * an empty string "", Clear::Null (sent as JSON null), or PHP null (omitted). Keys have at most 40 characters and
     * cannot contain '[' or ']'.
     *
     * @param array<array-key,mixed>|string|Clear|null $value
     */
    public static function clearableMetadata(#[\SensitiveParameter] array|string|Clear|null $value, bool $allow_null_values = false, bool $count_keys = true): void
    {
        if ($value === null || $value instanceof Clear) {
            return;
        }
        if (is_string($value)) {
            if ($value !== '') {
                throw new \InvalidArgumentException('String metadata must be the empty string "" to clear metadata.');
            }
            return;
        }
        if ($count_keys && count($value) > self::MAX_METADATA_PAIRS) {
            throw new \InvalidArgumentException(sprintf('Metadata can have at most %d keys.', self::MAX_METADATA_PAIRS));
        }
        foreach ($value as $key => $item) {
            $key_str = (string) $key;
            if (self::characters($key_str) > self::MAX_METADATA_KEY_LENGTH) {
                throw new \InvalidArgumentException(sprintf('Metadata keys can have at most %d characters.', self::MAX_METADATA_KEY_LENGTH));
            }
            if (preg_match(self::METADATA_KEY_FORBIDDEN, $key_str) === 1) {
                throw new \InvalidArgumentException('Metadata keys must not contain "[" or "]".');
            }
            if ($item === null) {
                if (!$allow_null_values) {
                    throw new \InvalidArgumentException('Metadata values on create must be strings, finite numbers, or booleans.');
                }
                continue;
            }
            if (is_string($item)) {
                if (self::characters($item) > self::MAX_METADATA_VALUE_LENGTH) {
                    throw new \InvalidArgumentException(sprintf('Metadata values can have at most %d characters.', self::MAX_METADATA_VALUE_LENGTH));
                }
                continue;
            }
            if (is_int($item) || is_bool($item)) {
                continue;
            }
            if (is_float($item)) {
                if (!is_finite($item)) {
                    throw new \InvalidArgumentException('Metadata number values must be finite.');
                }
                continue;
            }
            throw new \InvalidArgumentException('Metadata values must be strings, finite numbers, booleans, or null on update.');
        }
    }

    /** A team webhook subscription ID, matching webhook_[a-zA-Z0-9_-]+. */
    public static function webhookId(#[\SensitiveParameter] string $value, string $name = 'webhook.id'): void
    {
        if (preg_match(self::WEBHOOK_ID_PATTERN, $value) !== 1) {
            throw new \InvalidArgumentException("$name must match webhook_[a-zA-Z0-9_-]+.");
        }
    }

    /**
     * A list of strings, or null. With allowed, each string must be one of those values. With non_empty, the list needs
     * at least one item.
     *
     * @param ?array<array-key,mixed> $value
     * @param ?list<string> $allowed
     */
    public static function stringList(#[\SensitiveParameter] ?array $value, string $name, ?array $allowed = null, bool $non_empty = false): void
    {
        if ($value === null) {
            return;
        }
        if (!array_is_list($value) || array_filter($value, static fn ($item): bool => !is_string($item)) !== []) {
            throw new \InvalidArgumentException("$name must be a list of strings.");
        }
        if ($non_empty && $value === []) {
            throw new \InvalidArgumentException("$name must have at least one item.");
        }
        if ($allowed !== null && array_diff($value, $allowed) !== []) {
            throw new \InvalidArgumentException("$name items must be one of: " . implode(', ', $allowed) . '.');
        }
    }

    /** @param ?array<array-key,mixed> $value a JSON object as an associative array, or null; [] is the empty object */
    public static function objectArray(#[\SensitiveParameter] ?array $value, string $name): void
    {
        if ($value !== null && $value !== [] && array_is_list($value)) {
            throw new \InvalidArgumentException("$name must be an associative array, which is sent as a JSON object.");
        }
    }

    /**
     * A list of JSON objects as associative arrays, or null. With type_key, each object needs a string at that key.
     *
     * @param ?array<array-key,mixed> $value
     */
    public static function objectList(#[\SensitiveParameter] ?array $value, string $name, ?string $type_key = null): void
    {
        if ($value === null) {
            return;
        }
        if (!array_is_list($value)) {
            throw new \InvalidArgumentException("$name must be a list of objects.");
        }
        foreach ($value as $item) {
            if (!is_array($item) || ($item !== [] && array_is_list($item))) {
                throw new \InvalidArgumentException("$name must be a list of objects.");
            }
            if ($type_key !== null && !is_string($item[$type_key] ?? null)) {
                throw new \InvalidArgumentException("Each item of $name needs a string \"$type_key\".");
            }
        }
    }

    /** An integer from minimum to maximum, or null. */
    public static function range(#[\SensitiveParameter] ?int $value, int $minimum, int $maximum, string $name): void
    {
        if ($value !== null && ($value < $minimum || $value > $maximum)) {
            throw new \InvalidArgumentException("$name must be from $minimum to $maximum.");
        }
    }

    /** An integer from -MAX_SAFE_INTEGER to MAX_SAFE_INTEGER, the range of every integer in the API contract, or null. */
    public static function safeInteger(#[\SensitiveParameter] ?int $value, string $name): void
    {
        self::range($value, -self::MAX_SAFE_INTEGER, self::MAX_SAFE_INTEGER, $name);
    }

    /**
     * True when the nested object has the key. A key with null is an error: the API contract has no null for these
     * nested fields, so a null would reach the API as an invalid value.
     *
     * @param array<array-key,mixed> $object
     */
    public static function has(#[\SensitiveParameter] array $object, string $key, string $name): bool
    {
        if (!array_key_exists($key, $object)) {
            return false;
        }
        if ($object[$key] === null) {
            throw new \InvalidArgumentException("$name.$key must not be null; leave the key out instead.");
        }
        return true;
    }

    /**
     * A storage object: a JSON object whose expires_in, when it is there, is a string such as "30d".
     *
     * @param ?array<array-key,mixed> $storage
     */
    public static function storage(#[\SensitiveParameter] ?array $storage): void
    {
        self::objectArray($storage, 'storage');
        if ($storage !== null) {
            self::nestedString($storage, 'expires_in', 'storage');
        }
    }

    /**
     * A string at the key of a nested object, when the key is there.
     *
     * @param array<array-key,mixed> $object
     */
    public static function nestedString(#[\SensitiveParameter] array $object, string $key, string $name): void
    {
        if (self::has($object, $key, $name) && !is_string($object[$key])) {
            throw new \InvalidArgumentException("$name.$key must be a string.");
        }
    }

    /**
     * A list of strings at the key of a nested object, when the key is there. With allowed, each string must be one of
     * those values.
     *
     * @param array<array-key,mixed> $object
     * @param ?list<string> $allowed
     */
    public static function nestedStringList(#[\SensitiveParameter] array $object, string $key, string $name, ?array $allowed = null): void
    {
        if (!self::has($object, $key, $name)) {
            return;
        }
        if (!is_array($object[$key])) {
            throw new \InvalidArgumentException("$name.$key must be a list of strings.");
        }
        self::stringList($object[$key], "$name.$key", $allowed);
    }

    /**
     * A cursor that the API sent as a number, as an integer for the next query: 2.0 becomes 2. A fractional cursor, or one
     * outside the safe integer range, throws, because the API needs an integer back.
     */
    public static function cursor(#[\SensitiveParameter] int|float|null $value, string $name): ?int
    {
        if (is_float($value)) {
            if (!is_finite($value) || floor($value) !== $value || abs($value) > self::MAX_SAFE_INTEGER) {
                throw new \InvalidArgumentException("$name must be a whole number; the API needs an integer cursor.");
            }
            $value = (int) $value;
        }
        self::safeInteger($value, $name);
        return $value;
    }

    /** An integer from 1 to MAX_SAFE_INTEGER, or null. */
    public static function positive(#[\SensitiveParameter] ?int $value, string $name): void
    {
        self::range($value, 1, self::MAX_SAFE_INTEGER, $name);
    }

    /** A non-empty string. */
    public static function required(#[\SensitiveParameter] string $value, string $name): void
    {
        if ($value === '') {
            throw new \InvalidArgumentException("$name is required.");
        }
    }

    /** An absolute http or https URL, as the "uri" format of the API needs, or null. */
    public static function url(#[\SensitiveParameter] ?string $value, string $name): void
    {
        if ($value === null) {
            return;
        }
        $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));
        if (filter_var($value, FILTER_VALIDATE_URL) === false || !in_array($scheme, self::URL_SCHEMES, true)) {
            throw new \InvalidArgumentException("$name must be an absolute http or https URL.");
        }
    }

    /** A two-letter country code, such as "US", or null. */
    public static function country(#[\SensitiveParameter] ?string $value): void
    {
        if ($value !== null && self::characters($value) !== self::COUNTRY_CODE_LENGTH) {
            throw new \InvalidArgumentException('country must be a two-letter country code.');
        }
    }

    /** The number of UTF-8 characters, without ext-mbstring. */
    private static function characters(#[\SensitiveParameter] string $value): int
    {
        $count = preg_match_all('/./su', $value);
        return $count === false ? strlen($value) : $count;
    }
}
