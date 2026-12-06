<?php

declare(strict_types=1);

namespace Olostep;

/**
 * A wait stopped before the job completed. The job keeps running on the server. When a read failed with
 * TransportException at the deadline or after a cancellation, getPrevious() returns that error.
 */
final class PollingException extends SDKException
{
    /** @param ?APIResponse<JobData> $last_response the last status read, if any */
    public function __construct(
        public readonly PollingStopReason $reason,
        public readonly ?APIResponse $last_response = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($reason->message(), 0, $previous);
    }
}
