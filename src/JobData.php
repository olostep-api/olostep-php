<?php

declare(strict_types=1);

namespace Olostep;

/** A job that runs on the server, such as a batch or a crawl. Batches::wait() and Crawls::wait() read its status. */
abstract class JobData extends ResourceData
{
    /** The job status, such as "in_progress" or "completed". */
    public readonly string $status;

    /**
     * Reads the job status.
     *
     * @throws MalformedFieldException when the status is missing or not a string
     */
    public function __construct(#[\SensitiveParameter] \stdClass $raw)
    {
        parent::__construct($raw);
        $this->status = (new Fields($raw))->requiredString('status');
    }
}
