<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Contracts;

/**
 * How long work tells the run it belongs to that it is alive, and hears that it is to stop. Made by `work` for each
 * run. Without a run there is `Missing\NoPulse`, which hears nothing.
 */
interface Pulse
{
    /** Called between two pieces of work, at least every half minute. False: end now, at the next safe place. */
    public function beat(?string $step = null, ?int $done = null, ?int $known = null): bool;
}
