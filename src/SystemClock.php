<?php

declare(strict_types=1);

namespace Olostep;

/** The default clock: hrtime() and usleep(). */
final class SystemClock implements Clock
{
    private const NANOSECONDS_PER_SECOND = 1_000_000_000;
    private const MICROSECONDS_PER_SECOND = 1_000_000;

    /** The monotonic time in seconds. */
    public function now(): float
    {
        return hrtime(true) / self::NANOSECONDS_PER_SECOND;
    }

    /** Waits for the given number of seconds; zero or less returns at once. */
    public function sleep(float $seconds): void
    {
        if ($seconds > 0) {
            usleep((int) min(PHP_INT_MAX, ceil($seconds * self::MICROSECONDS_PER_SECOND)));
        }
    }
}
