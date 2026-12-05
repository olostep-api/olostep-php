<?php

declare(strict_types=1);

namespace Olostep;

/** The job statuses that a wait acts on. Any other status stops the wait. */
final class JobStatus
{
    /** The job is done. A wait returns the response. */
    public const COMPLETED = 'completed';
    /** The job still runs. A wait reads it again. */
    public const IN_PROGRESS = 'in_progress';
}
