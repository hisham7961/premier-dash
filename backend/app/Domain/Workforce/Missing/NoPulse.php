<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Missing;

use App\Domain\Workforce\Contracts\Pulse;

/** For work outside a run: nobody listens and nobody stops it. */
final readonly class NoPulse implements Pulse
{
    public function beat(?string $step = null, ?int $done = null, ?int $known = null): bool
    {
        return true;
    }
}
