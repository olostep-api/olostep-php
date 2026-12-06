<?php

declare(strict_types=1);

namespace Olostep;

/** A crawl. The pages are in Crawls::listPages(). */
final class CrawlData extends JobData
{
    /** The crawl ID. */
    public readonly string $id;
    /** Always "crawl". */
    public readonly string $object;
    /** The creation time, in seconds since the Unix epoch. */
    public readonly int|float $created;
    /** The URL where the crawl started. */
    public readonly string $start_url;
    /** The number of pages that the crawl found so far, or null when the response has none. */
    public readonly int|float|null $pages_count;
    /** The credits that the crawl used, or null. */
    public readonly int|float|null $credits_consumed;
    /** The cost in US dollars, or null. */
    public readonly int|float|null $cost_usd;

    /**
     * Reads and checks a response.
     *
     * @throws MalformedFieldException when it breaks the API contract
     */
    public function __construct(#[\SensitiveParameter] \stdClass $raw)
    {
        parent::__construct($raw);
        $fields = new Fields($raw);
        $this->id = $fields->requiredString('id');
        $this->object = $fields->requiredConstant('object', 'crawl');
        $this->created = $fields->requiredNumber('created');
        $this->start_url = $fields->requiredString('start_url');
        $this->pages_count = $fields->number('pages_count');
        $this->credits_consumed = $fields->number('credits_consumed', nullable: true);
        $this->cost_usd = $fields->number('cost_usd', nullable: true);
    }
}
