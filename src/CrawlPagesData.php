<?php

declare(strict_types=1);

namespace Olostep;

/** One page of Crawls::listPages(). Each page has a string id, retrieve_id, and url. */
final class CrawlPagesData extends ResourceData
{
    /** The crawl ID, or null when the response has none. */
    public readonly ?string $crawl_id;
    /** Always "crawl". */
    public readonly string $object;
    /** The crawl status. */
    public readonly string $status;
    /** @var list<\stdClass> */
    public readonly array $pages;
    /** The page count that the API reports. */
    public readonly int|float $pages_count;
    /**
     * The cursor of the next page as the API sent it, or null on the last page. Pass it as CrawlPagesQuery(cursor: ...):
     * a whole number such as 2.0 becomes 2 there, and a fractional cursor throws \InvalidArgumentException there. So the
     * pages of this response are always readable.
     */
    public readonly int|float|null $cursor;
    /** external_urls and failed_urls, each a list of strings (deprecated by the API). */
    public readonly ?\stdClass $metadata;
    /** @var ?list<string> external URLs collected across the crawl */
    public readonly ?array $external_urls;
    /** @var ?list<string> URLs that failed to scrape across the crawl */
    public readonly ?array $failed_urls;

    /**
     * Reads and checks a response.
     *
     * @throws MalformedFieldException when it breaks the API contract
     */
    public function __construct(#[\SensitiveParameter] \stdClass $raw)
    {
        parent::__construct($raw);
        $fields = new Fields($raw);
        $this->crawl_id = $fields->string('crawl_id');
        $this->object = $fields->requiredConstant('object', 'crawl');
        $this->status = $fields->requiredString('status');
        $this->pages = $fields->requiredObjects('pages');
        $this->pages_count = $fields->requiredNumber('pages_count');
        $this->cursor = $fields->number('cursor');
        $this->metadata = $fields->object('metadata');
        $this->external_urls = $fields->strings('external_urls');
        $this->failed_urls = $fields->strings('failed_urls');
        foreach ($this->pages as $index => $page) {
            $row = $fields->nested($page, "pages[$index]");
            $row->requiredString('id');
            $row->requiredString('retrieve_id');
            $row->requiredString('url');
            $row->boolean('is_external');
            $row->string('html_content', nullable: true);
            $row->string('markdown_content', nullable: true);
        }
        if ($this->metadata !== null) {
            $metadata = $fields->nested($this->metadata, 'metadata');
            $metadata->strings('external_urls');
            $metadata->strings('failed_urls');
        }
    }
}
