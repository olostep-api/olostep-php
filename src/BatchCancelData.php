<?php

declare(strict_types=1);

namespace Olostep;

/** The result of Batches::cancel(). Items that already run are not cancelled and can still finish. */
final class BatchCancelData extends ResourceData
{
    /** The number of items in the batch. */
    public readonly int $total_count;
    /** The items that were finished or cancelled before this call. */
    public readonly int $done_count;
    /** The items that run now; this call does not cancel them. */
    public readonly int $in_flight_count;
    /** The queued items that this call cancelled. */
    public readonly int $canceled_count;

    /**
     * Reads and checks a response.
     *
     * @throws MalformedFieldException when it breaks the API contract
     */
    public function __construct(#[\SensitiveParameter] \stdClass $raw)
    {
        parent::__construct($raw);
        $fields = new Fields($raw);
        $this->total_count = $fields->requiredInteger('total_count', 0);
        $this->done_count = $fields->requiredInteger('done_count', 0);
        $this->in_flight_count = $fields->requiredInteger('in_flight_count', 0);
        $this->canceled_count = $fields->requiredInteger('canceled_count', 0);
    }
}
