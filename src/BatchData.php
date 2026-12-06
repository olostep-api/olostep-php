<?php

declare(strict_types=1);

namespace Olostep;

/** A batch. The items are in Batches::listItems() and Batches::pages(). */
final class BatchData extends JobData
{
    /** The batch ID. */
    public readonly string $id;
    /** Always "batch". */
    public readonly string $object;
    /** The creation time, in seconds since the Unix epoch. */
    public readonly int|float $created;
    /** The completion time, or null while the batch runs. */
    public readonly int|float|null $completed_at;
    /** The number of URLs in the batch. */
    public readonly int $total_urls;
    /** The number of URLs that are done. */
    public readonly int $completed_urls;
    /** The metadata of the batch, or null when the response has none. */
    public readonly ?\stdClass $metadata;
    /** The credits that the batch used, or null. */
    public readonly int|float|null $credits_consumed;
    /** The cost in US dollars, or null. */
    public readonly int|float|null $cost_usd;
    /**
     * Set when some results could not be written to storage, or null when the response has none. It has a string type,
     * such as "storage_write_failed", and a string message.
     */
    public readonly ?\stdClass $error;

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
        $this->object = $fields->requiredConstant('object', 'batch');
        $this->created = $fields->requiredNumber('created');
        $this->completed_at = $fields->number('completed_at', nullable: true);
        $this->total_urls = $fields->requiredInteger('total_urls');
        $this->completed_urls = $fields->requiredInteger('completed_urls');
        $this->metadata = $fields->object('metadata');
        $this->credits_consumed = $fields->number('credits_consumed', nullable: true);
        $this->cost_usd = $fields->number('cost_usd', nullable: true);
        $this->error = $fields->object('error');
        if ($this->error !== null) {
            $error = $fields->nested($this->error, 'error');
            $error->requiredString('type');
            $error->requiredString('message');
        }
    }
}
