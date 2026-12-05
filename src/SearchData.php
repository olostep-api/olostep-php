<?php

declare(strict_types=1);

namespace Olostep;

/**
 * A search. links, people, and companies are the rows of result; each link has a string url. parameters are the
 * filters that the server used for a people or companies search.
 */
final class SearchData extends ResourceData
{
    /** The fields of a link that are a string or null. */
    private const LINK_TEXT = ['title', 'description', 'published_at', 'markdown_content', 'html_content'];
    /** The text filters in result.parameters. */
    private const PARAMETER_TEXT = ['name', 'job_title', 'location', 'current_employer'];
    /** The integer filters in result.parameters. */
    private const PARAMETER_INTEGERS = ['years_of_experience', 'size', 'revenue_usd'];

    /** The search ID. */
    public readonly string $id;
    /** The object type, or null when the response has none. */
    public readonly ?string $object;
    /** The creation time, in seconds since the Unix epoch. */
    public readonly int|float $created;
    /** The query, or "[redacted]" for a search with zero_data_retention. */
    public readonly string $query;
    /** The result object, or null when the response has none. */
    public readonly ?\stdClass $result;
    /** The metadata of the search, or null. */
    public readonly ?\stdClass $metadata;
    /** The credits that the search used, or null when the response has none. */
    public readonly int|float|null $credits_consumed;
    /** @var list<\stdClass> */
    public readonly array $links;
    /** @var list<\stdClass> */
    public readonly array $people;
    /** @var list<\stdClass> */
    public readonly array $companies;
    /** The filters that the server used for a people or companies search, or null. */
    public readonly ?\stdClass $parameters;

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
        $this->object = $fields->string('object');
        $this->created = $fields->requiredNumber('created');
        $this->query = $fields->requiredString('query');
        $this->result = $fields->object('result');
        $this->metadata = $fields->object('metadata', nullable: true);
        $this->credits_consumed = $fields->number('credits_consumed');
        $result = $fields->nested($this->result ?? new \stdClass(), 'result');
        $this->links = $result->objects('links') ?? [];
        $this->people = $result->objects('people') ?? [];
        $this->companies = $result->objects('companies') ?? [];
        $this->parameters = $result->object('parameters');
        $result->string('json_content', nullable: true);
        $result->string('json_hosted_url', nullable: true);
        foreach ($this->links as $index => $link) {
            $row = $result->nested($link, "links[$index]");
            $row->requiredString('url');
            foreach (self::LINK_TEXT as $name) {
                $row->string($name, nullable: true);
            }
        }
        if ($this->parameters !== null) {
            $parameters = $result->nested($this->parameters, 'parameters');
            foreach (self::PARAMETER_TEXT as $name) {
                $parameters->string($name);
            }
            foreach (self::PARAMETER_INTEGERS as $name) {
                $parameters->integer($name);
            }
        }
    }
}
