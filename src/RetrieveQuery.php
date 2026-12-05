<?php

declare(strict_types=1);

namespace Olostep;

/** Query parameters of Client::retrieve(). */
final class RetrieveQuery
{
    /**
     * @param string $retrieve_id the retrieve_id of a scrape, a batch item, or a crawl page
     * @param ?list<string> $formats such as ['markdown', 'html']; null returns the stored formats
     */
    public function __construct(#[\SensitiveParameter] public readonly string $retrieve_id, #[\SensitiveParameter] public readonly ?array $formats = null)
    {
        Validate::required($retrieve_id, 'retrieve_id');
        Validate::stringList($formats, 'formats');
    }

    /** @return array<string,string|list<string>> the parameters that are set */
    public function toArray(): array
    {
        return array_filter(get_object_vars($this), static fn ($value): bool => $value !== null);
    }
}
