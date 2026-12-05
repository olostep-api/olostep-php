<?php

declare(strict_types=1);

namespace Olostep;

/** A map of the URLs of a website. */
final class MapData extends ResourceData
{
    /** The map ID. */
    public readonly string $id;
    /** @var list<string> */
    public readonly array $urls;
    /** The URL count that the API reports. */
    public readonly int $urls_count;
    /** Send it in MapRequest::cursor to read more URLs; null when there are no more. */
    public readonly ?string $cursor;
    /** The credits that the map used, or null. */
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
        $this->urls = $fields->requiredStrings('urls');
        $this->urls_count = $fields->requiredInteger('urls_count');
        $this->cursor = $fields->string('cursor', nullable: true);
        $this->credits_consumed = $fields->number('credits_consumed', nullable: true);
        $this->cost_usd = $fields->number('cost_usd', nullable: true);
    }
}
