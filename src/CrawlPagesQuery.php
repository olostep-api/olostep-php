<?php

declare(strict_types=1);

namespace Olostep;

/** Query parameters of Crawls::listPages(). */
final class CrawlPagesQuery
{
    /** The values that formats accepts. */
    public const FORMATS = ['html', 'markdown'];

    /** The cursor as an integer, or null for the first page. */
    public readonly ?int $cursor;

    /**
     * @param int|float|null $cursor the cursor of the previous page, such as CrawlPagesData::$cursor; 0 is valid. The
     *     API sends the cursor as a number: a whole number such as 2.0 becomes 2, and a fractional cursor throws
     *     \InvalidArgumentException here, before any request
     * @param ?int $limit pages per page
     * @param ?list<string> $formats from FORMATS; deprecated by the REST API, so use Client::retrieve() for page content
     */
    public function __construct(
        #[\SensitiveParameter] int|float|null $cursor = null,
        #[\SensitiveParameter] public readonly ?int $limit = null,
        #[\SensitiveParameter] public readonly ?string $search_query = null,
        #[\SensitiveParameter] public readonly ?array $formats = null,
    ) {
        $this->cursor = Validate::cursor($cursor, 'cursor');
        Validate::safeInteger($limit, 'limit');
        Validate::stringList($formats, 'formats', self::FORMATS);
    }

    /** @return array<string,int|string|list<string>> the parameters that are set */
    public function toArray(): array
    {
        return array_filter(get_object_vars($this), static fn ($value): bool => $value !== null);
    }
}
