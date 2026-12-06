<?php

declare(strict_types=1);

namespace Olostep;

/** The body of Crawls::create(): POST /v1/crawls. */
final class CrawlRequest extends BodyRequest
{
    /** The values that scrape_options['formats'] accepts. */
    public const SCRAPE_FORMATS = ['html', 'markdown', 'text', 'json', 'screenshot'];

    /**
     * Integer limits are from 1 to 2^53 - 1. timeout ends the crawl after that many seconds; it is a crawl setting, not
     * the client's HTTP timeout.
     *
     * @param string $start_url an absolute http or https URL
     * @param ?string $webhook an absolute http or https URL
     * @param ?array<string,mixed> $storage
     * @param ?list<string> $include_urls
     * @param ?list<string> $exclude_urls
     * @param ?array<string,mixed> $scrape_options formats (from SCRAPE_FORMATS), parser, and more
     * @param array<string,mixed> $extra
     */
    public function __construct(
        #[\SensitiveParameter] public readonly string $start_url,
        public readonly ?int $max_pages = null,
        #[\SensitiveParameter] public readonly ?array $storage = null,
        #[\SensitiveParameter] public readonly ?array $include_urls = null,
        #[\SensitiveParameter] public readonly ?array $exclude_urls = null,
        public readonly ?int $max_depth = null,
        public readonly ?bool $include_external = null,
        public readonly ?bool $include_subdomain = null,
        #[\SensitiveParameter] public readonly ?string $search_query = null,
        public readonly ?int $top_n = null,
        #[\SensitiveParameter] public readonly ?string $webhook = null,
        public readonly ?int $timeout = null,
        public readonly ?bool $follow_robots_txt = null,
        #[\SensitiveParameter] public readonly ?array $scrape_options = null,
        #[\SensitiveParameter] public readonly array $extra = [],
    ) {
        Validate::url($start_url, 'start_url');
        Validate::url($webhook, 'webhook');
        Validate::positive($max_pages, 'max_pages');
        Validate::positive($max_depth, 'max_depth');
        Validate::positive($top_n, 'top_n');
        Validate::positive($timeout, 'timeout');
        Validate::stringList($include_urls, 'include_urls');
        Validate::stringList($exclude_urls, 'exclude_urls');
        Validate::storage($storage);
        Validate::objectArray($scrape_options, 'scrape_options');
        if ($scrape_options !== null) {
            Validate::nestedStringList($scrape_options, 'formats', 'scrape_options', self::SCRAPE_FORMATS);
            Validate::nestedString($scrape_options, 'parser', 'scrape_options');
        }
    }

    protected function objectFields(): array
    {
        return ['storage', 'scrape_options'];
    }
}
