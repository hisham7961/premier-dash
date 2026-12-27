<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations;

use WeakReference;

/** What was found out is known for one request. Whoever outlives it, as a controller of a program that stays up does, asks anew. */
trait ForOneRequest
{
    /** @var WeakReference<object>|null */
    private ?WeakReference $asked = null;

    private function isAnotherRequest(): bool
    {
        $now = request();

        if ($this->asked?->get() === $now) {
            return false;
        }

        $this->asked = WeakReference::create($now);

        return true;
    }
}
