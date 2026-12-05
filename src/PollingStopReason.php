<?php

declare(strict_types=1);

namespace Olostep;

/** Why a wait stopped before the job completed. */
enum PollingStopReason: string
{
    /** The local deadline passed, between reads or during a read that ended with TransportException. */
    case Deadline = 'deadline';
    /** The job has a status other than in_progress or completed. */
    case UnknownStatus = 'unknown_status';
    /** The CancellationToken was cancelled. */
    case Cancelled = 'cancelled';

    /** A short message that holds no response data. */
    public function message(): string
    {
        return match ($this) {
            self::Deadline => 'Local polling deadline reached; the server job was not cancelled.',
            self::UnknownStatus => 'Polling stopped at an unrecognized job status.',
            self::Cancelled => 'Polling was cancelled locally; the server job was not cancelled.',
        };
    }
}
