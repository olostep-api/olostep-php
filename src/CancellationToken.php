<?php

declare(strict_types=1);

namespace Olostep;

/**
 * Stops a wait early. Call cancel() from a signal handler or another callback. The wait checks the token before each
 * status read, after each read, and several times a second while it pauses between reads. It cannot stop a read that is
 * already in progress; that read ends at its timeout.
 */
final class CancellationToken
{
    private bool $cancelled = false;

    /** Asks the wait to stop. The job on the server keeps running. */
    public function cancel(): void
    {
        $this->cancelled = true;
    }

    /** True after cancel(). */
    public function isCancelled(): bool
    {
        return $this->cancelled;
    }
}
