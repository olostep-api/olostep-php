<?php

declare(strict_types=1);

namespace Olostep;

/** The body of Crawls::create(): POST /v1/crawls. */
final class CrawlRequest extends BodyRequest
{
    /** The values that scrape_options['formats'] accepts. */
    public const SCRAPE_FORMATS = ['html', 'markdown', 'text', 'json', 'screenshot'];
    /** A webhook event: the crawl completed. */
    public const WEBHOOK_COMPLETED = 'crawl.completed';

    /**
     * Integer limits are from 1 to 2^53 - 1. timeout ends the crawl after that many seconds; it is a crawl setting, not
     * the client's HTTP timeout.
     *
     * @param string $start_url an absolute http or https URL
     * @param string|array<string,mixed>|bool|Clear|null $webhook a URL, ['endpoint' => ...], ['id' => 'webhook_...'],
     *     ['url' => ..., 'events' => [CrawlRequest::WEBHOOK_COMPLETED]], '', Clear::Null, or false
     * @param ?array<string,mixed> $storage
     * @param ?list<string> $include_urls
     * @param ?list<string> $exclude_urls
     * @param ?array<string,mixed> $scrape_options formats (from SCRAPE_FORMATS), parser, and more
     * @param string|array<string,mixed>|Clear|null $webhook_url legacy URL or ['endpoint' => ...] alias
     * @param array<array-key,mixed>|string|Clear|null $metadata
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
        #[\SensitiveParameter] public readonly string|array|bool|Clear|null $webhook = null,
        public readonly ?int $timeout = null,
        public readonly ?bool $follow_robots_txt = null,
        #[\SensitiveParameter] public readonly ?array $scrape_options = null,
        #[\SensitiveParameter] public readonly string|array|Clear|null $webhook_url = null,
        #[\SensitiveParameter] public readonly array|string|Clear|null $metadata = null,
        #[\SensitiveParameter] public readonly array $extra = [],
    ) {
        Validate::url($start_url, 'start_url');
        self::validateWebhook($webhook);
        self::validateWebhookUrl($webhook_url);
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
        Validate::clearableMetadata($metadata, allow_null_values: false, count_keys: true);
    }

    protected function objectFields(): array
    {
        return ['storage', 'scrape_options', 'webhook', 'webhook_url', 'metadata'];
    }

    /** @param string|array<array-key,mixed>|bool|Clear|null $webhook */
    private static function validateWebhook(#[\SensitiveParameter] string|array|bool|Clear|null $webhook): void
    {
        if ($webhook === null || $webhook instanceof Clear || $webhook === '') {
            return;
        }
        if (is_bool($webhook)) {
            if ($webhook !== false) {
                throw new \InvalidArgumentException('A boolean webhook must be false to suppress delivery.');
            }
            return;
        }
        if (is_string($webhook)) {
            Validate::url($webhook, 'webhook');
            return;
        }
        if (array_key_exists('id', $webhook)) {
            if (count($webhook) !== 1 || !is_string($webhook['id'])) {
                throw new \InvalidArgumentException('A crawl webhook ID object must contain only a string "id".');
            }
            Validate::webhookId($webhook['id']);
            return;
        }
        if (array_key_exists('endpoint', $webhook)) {
            if (array_key_exists('url', $webhook) || array_key_exists('events', $webhook) || !is_string($webhook['endpoint'])) {
                throw new \InvalidArgumentException('A crawl webhook endpoint object needs a string "endpoint" and cannot mix with "url" or "events".');
            }
            Validate::url($webhook['endpoint'], 'webhook.endpoint');
            return;
        }
        $url = $webhook['url'] ?? null;
        $events = $webhook['events'] ?? null;
        if (count($webhook) !== 2 || !is_string($url) || !is_array($events)) {
            throw new \InvalidArgumentException('A crawl webhook array needs "endpoint", "id", or "url" with "events".');
        }
        Validate::url($url, 'webhook.url');
        Validate::stringList($events, 'webhook.events', [self::WEBHOOK_COMPLETED]);
        if (count($events) > 1) {
            throw new \InvalidArgumentException('webhook.events can have at most 1 item.');
        }
    }

    /** @param string|array<array-key,mixed>|Clear|null $webhook_url */
    private static function validateWebhookUrl(#[\SensitiveParameter] string|array|Clear|null $webhook_url): void
    {
        if ($webhook_url === null || $webhook_url instanceof Clear || $webhook_url === '') {
            return;
        }
        if (is_string($webhook_url)) {
            Validate::url($webhook_url, 'webhook_url');
            return;
        }
        if (!is_string($webhook_url['endpoint'] ?? null)) {
            throw new \InvalidArgumentException('A webhook_url array needs a string "endpoint".');
        }
        Validate::url($webhook_url['endpoint'], 'webhook_url.endpoint');
    }
}
