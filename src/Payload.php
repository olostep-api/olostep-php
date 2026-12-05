<?php

declare(strict_types=1);

namespace Olostep;

/**
 * Holds a request or response body. get() returns it. var_export(), print_r(), var_dump(), and json_encode() show only
 * "[REDACTED]", and serialize() keeps nothing, so a body never reaches diagnostic output by accident. After
 * unserialize(), get() returns null.
 *
 * @internal
 */
final class Payload implements \JsonSerializable
{
    private const REDACTED = '[REDACTED]';

    private readonly \Closure $value;

    /** @param mixed $value the body; it stays inside a closure */
    public function __construct(#[\SensitiveParameter] mixed $value)
    {
        $this->value = static fn (): mixed => $value;
    }

    /** The body. */
    public function get(): mixed
    {
        return ($this->value)();
    }

    /** The body as a string; an empty string when it is not one. */
    public function text(): string
    {
        $value = $this->get();
        return is_string($value) ? $value : '';
    }

    /** @return array<string,string> the payload for var_dump() and print_r(), redacted */
    public function __debugInfo(): array
    {
        return ['value' => self::REDACTED];
    }

    /** The payload for json_encode(), redacted. */
    public function jsonSerialize(): string
    {
        return self::REDACTED;
    }

    /** @return array<string,string> the payload for serialize(), redacted */
    public function __serialize(): array
    {
        return ['value' => self::REDACTED];
    }

    /** @param array<string,mixed> $data */
    public function __unserialize(array $data): void
    {
        $this->value = static fn (): mixed => null;
    }
}
