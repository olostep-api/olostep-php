<?php

declare(strict_types=1);

namespace Olostep;

/** The operations of one API resource. Use them through the properties of Client, such as $client->scrapes. */
abstract class Resource
{
    /** @internal Client creates the resources. */
    public function __construct(protected readonly Client $client)
    {
    }

    /**
     * Characters that a layer which decodes the path before routing could read as another route: path separators,
     * percent signs, query and fragment marks, white space, and control characters.
     */
    private const UNSAFE_ID_CHARACTERS = '~[/\\\\%?#\x00-\x20\x7f]~';
    /** Unicode white space and control characters, such as a no-break space. An ID that is not valid UTF-8 also matches. */
    private const UNSAFE_UNICODE_ID_CHARACTERS = '~[\p{Z}\p{Cc}]~u';

    /** Encodes an ID as one path segment. Nothing is sent when the ID is unsafe. */
    protected static function id(#[\SensitiveParameter] string $id): string
    {
        // preg_match() returns false for an ID that is not valid UTF-8, so only 0 means that the ID is safe.
        if ($id === '' || $id === '.' || $id === '..' || preg_match(self::UNSAFE_ID_CHARACTERS, $id) === 1 || preg_match(self::UNSAFE_UNICODE_ID_CHARACTERS, $id) !== 0) {
            throw new \InvalidArgumentException('A resource ID must not be empty or a dot segment, and must not contain /, \\, %, ?, #, white space, or control characters.');
        }
        return rawurlencode($id);
    }

    /**
     * Builds the optional Idempotency-Key header array for write endpoints.
     *
     * @return ?array<string,string>
     */
    protected static function idempotencyHeaders(#[\SensitiveParameter] ?string $idempotency_key): ?array
    {
        if ($idempotency_key === null) {
            return null;
        }
        return [Client::HEADER_IDEMPOTENCY_KEY => $idempotency_key];
    }
}
