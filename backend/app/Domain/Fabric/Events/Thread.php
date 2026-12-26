<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Events;

use Closure;
use Illuminate\Support\Str;

/** The number that runs through a message or a reading, the facts it brought, the events they set off and what came of those. */
final class Thread
{
    private ?string $current = null;

    /**
     * @template T
     *
     * @param  Closure(): T  $does
     * @return T
     */
    public function during(string $correlation, Closure $does): mixed
    {
        $before = $this->current;
        $this->current = mb_substr($correlation, 0, 64);

        try {
            return $does();
        } finally {
            $this->current = $before;
        }
    }

    public function current(): string
    {
        return $this->current ?? (string) Str::uuid();
    }

    public function isRunning(): bool
    {
        return $this->current !== null;
    }
}
