<?php

declare(strict_types=1);

namespace Olostep;

/** The body of Searches::create(): POST /v1/searches. */
final class SearchRequest extends BodyRequest
{
    /** The smallest number of links. */
    public const MIN_LIMIT = 1;
    /** The largest number of links. */
    public const MAX_LIMIT = 25;
    /** The shortest scrape_options timeout, in seconds. */
    public const MIN_SCRAPE_TIMEOUT = 1;
    /** The longest scrape_options timeout, in seconds. */
    public const MAX_SCRAPE_TIMEOUT = 60;
    /** The values that scrape_options['formats'] accepts. */
    public const SCRAPE_FORMATS = ['html', 'markdown'];

    /**
     * @param ?string $query the search in natural language, not empty or blank; required unless a people or companies
     *     category has parameters, and then null leaves it out
     * @param ?int $limit the number of links, from 1 to 25
     * @param ?list<string> $include_domains
     * @param ?list<string> $exclude_domains
     * @param ?bool $fast_mode true asks for a direct, low-latency search that uses the query as written. It is not in the
     *     OpenAPI contract of 4 December 2026, but the public API reference (features/search) documents it
     * @param ?array<string,mixed> $scrape_options scrapes each result: formats (from SCRAPE_FORMATS),
     *     remove_css_selectors (a string), and timeout (1 to 60 seconds)
     * @param ?array<string,mixed> $storage
     * @param ?bool $zero_data_retention true keeps no search result on the server: the result comes back inline in
     *     result.json_content, and the query is stored as "[redacted]"; it cannot be combined with storage or
     *     scrape_options
     * @param array<array-key,mixed>|string|Clear|null $metadata
     * @param array<string,mixed> $extra
     */
    public function __construct(
        #[\SensitiveParameter] public readonly ?string $query = null,
        public readonly ?int $limit = null,
        #[\SensitiveParameter] public readonly ?array $include_domains = null,
        #[\SensitiveParameter] public readonly ?array $exclude_domains = null,
        public readonly ?bool $fast_mode = null,
        #[\SensitiveParameter] public readonly ?array $scrape_options = null,
        #[\SensitiveParameter] public readonly ?array $storage = null,
        #[\SensitiveParameter] public readonly ?SearchCategory $category = null,
        public readonly ?bool $zero_data_retention = null,
        #[\SensitiveParameter] public readonly array|string|Clear|null $metadata = null,
        #[\SensitiveParameter] public readonly array $extra = [],
    ) {
        if ($query !== null && trim($query) === '') {
            throw new \InvalidArgumentException('Search query must not be empty or blank; leave it out for a people or companies search with parameters.');
        }
        if ($query === null && $category?->acceptsMissingQuery() !== true) {
            throw new \InvalidArgumentException('Search query is required unless a people or companies search has parameters.');
        }
        if ($zero_data_retention === true && ($storage !== null || $scrape_options !== null)) {
            throw new \InvalidArgumentException('zero_data_retention cannot be combined with storage or scrape_options.');
        }
        self::validateOptions($limit, $include_domains, $exclude_domains, $scrape_options, $storage);
        Validate::clearableMetadata($metadata, allow_null_values: false, count_keys: true);
    }

    /**
     * @param ?array<array-key,mixed> $include_domains
     * @param ?array<array-key,mixed> $exclude_domains
     * @param ?array<array-key,mixed> $scrape_options
     * @param ?array<array-key,mixed> $storage
     */
    private static function validateOptions(
        ?int $limit,
        #[\SensitiveParameter] ?array $include_domains,
        #[\SensitiveParameter] ?array $exclude_domains,
        #[\SensitiveParameter] ?array $scrape_options,
        #[\SensitiveParameter] ?array $storage,
    ): void
    {
        Validate::range($limit, self::MIN_LIMIT, self::MAX_LIMIT, 'limit');
        Validate::stringList($include_domains, 'include_domains');
        Validate::stringList($exclude_domains, 'exclude_domains');
        Validate::objectArray($scrape_options, 'scrape_options');
        Validate::storage($storage);
        if ($scrape_options === null) {
            return;
        }
        Validate::nestedStringList($scrape_options, 'formats', 'scrape_options', self::SCRAPE_FORMATS);
        Validate::nestedString($scrape_options, 'remove_css_selectors', 'scrape_options');
        if (Validate::has($scrape_options, 'timeout', 'scrape_options')) {
            $timeout = $scrape_options['timeout'];
            if (!is_int($timeout)) {
                throw new \InvalidArgumentException('scrape_options.timeout must be an integer.');
            }
            Validate::range($timeout, self::MIN_SCRAPE_TIMEOUT, self::MAX_SCRAPE_TIMEOUT, 'scrape_options.timeout');
        }
    }

    protected function objectFields(): array
    {
        return ['scrape_options', 'storage', 'metadata'];
    }
}
