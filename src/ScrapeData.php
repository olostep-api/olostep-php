<?php

declare(strict_types=1);

namespace Olostep;

/** A scrape. result holds the content in the formats that the request asked for. */
final class ScrapeData extends ResourceData
{
    /** The fields of result that hold content or a hosted URL. Each is a string or null. */
    private const RESULT_TEXT = [
        'html_content', 'markdown_content', 'text_content', 'json_content', 'html_hosted_url', 'markdown_hosted_url',
        'text_hosted_url', 'json_hosted_url', 'screenshot_hosted_url',
    ];

    /** The scrape ID. */
    public readonly string $id;
    /** Always "scrape". */
    public readonly string $object;
    /** The creation time, in seconds since the Unix epoch. */
    public readonly int $created;
    /** The URL that was scraped. */
    public readonly string $url;
    /** The ID that Client::retrieve() reads the stored content with. */
    public readonly string $retrieve_id;
    /** The content, such as markdown_content and html_content, and hosted URLs. Absent formats are null. */
    public readonly \stdClass $result;
    /** The metadata of the scrape, or null when the response has none. */
    public readonly ?\stdClass $metadata;
    /** Not part of the API contract; null when the response does not have it. */
    public readonly int|float|null $credits_consumed;
    /** Not part of the API contract; null when the response does not have it. */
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
        $this->object = $fields->requiredConstant('object', 'scrape');
        $this->created = $fields->requiredInteger('created');
        $this->url = $fields->requiredString('url');
        $this->retrieve_id = $fields->requiredString('retrieve_id');
        $this->result = $fields->requiredObject('result');
        $this->metadata = $fields->object('metadata');
        $this->credits_consumed = $fields->number('credits_consumed', nullable: true);
        $this->cost_usd = $fields->number('cost_usd', nullable: true);
        $result = $fields->nested($this->result, 'result');
        foreach (self::RESULT_TEXT as $name) {
            $result->string($name, nullable: true);
        }
        $result->list('links_on_page', nullable: true);
        $result->object('page_metadata');
    }
}
