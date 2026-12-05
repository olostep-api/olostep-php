<?php

declare(strict_types=1);

namespace Olostep;

/** A monotonic clock. Tests inject a fake one to check waiting without sleeping. */
interface Clock
{
    /** The current time in seconds. Only differences between two calls matter. */
    public function now(): float;

    /** Waits for the given number of seconds. */
    public function sleep(float $seconds): void;
}
