<?php

declare(strict_types=1);

namespace Olostep;

/** The body of Maps::create(): POST /v1/maps. */
final class MapRequest extends BodyRequest
{
    /**
     * @param string $url an absolute http or https URL
     * @param ?array<string,mixed> $storage
     * @param ?int $top_n from 1 to 2^53 - 1
     * @param ?list<string> $include_urls
     * @param ?list<string> $exclude_urls
     * @param ?string $cursor the cursor of a previous MapData, to read more URLs
     * @param array<array-key,mixed>|string|Clear|null $metadata
     * @param array<string,mixed> $extra
     */
    public function __construct(
        #[\SensitiveParameter] public readonly string $url,
        #[\SensitiveParameter] public readonly ?array $storage = null,
        #[\SensitiveParameter] public readonly ?string $search_query = null,
        public readonly ?int $top_n = null,
        public readonly ?bool $include_subdomain = null,
        #[\SensitiveParameter] public readonly ?array $include_urls = null,
        #[\SensitiveParameter] public readonly ?array $exclude_urls = null,
        #[\SensitiveParameter] public readonly ?string $cursor = null,
        #[\SensitiveParameter] public readonly array|string|Clear|null $metadata = null,
        #[\SensitiveParameter] public readonly array $extra = [],
    ) {
        Validate::url($url, 'url');
        Validate::positive($top_n, 'top_n');
        Validate::stringList($include_urls, 'include_urls');
        Validate::stringList($exclude_urls, 'exclude_urls');
        Validate::storage($storage);
        Validate::clearableMetadata($metadata, allow_null_values: false, count_keys: true);
    }

    protected function objectFields(): array
    {
        return ['storage', 'metadata'];
    }
}
