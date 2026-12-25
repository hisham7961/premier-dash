<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Missing;

use App\Domain\Workforce\Contracts\Purse;
use App\Domain\Workforce\Costs\Amounts;

/** Nothing in it. What is known to be free may be done, and nothing else. */
final readonly class EmptyPurse implements Purse
{
    public function allows(Amounts $next): bool
    {
        return $next->isFree();
    }

    public function taken(): Amounts
    {
        return Amounts::nothing();
    }

    public function left(): Amounts
    {
        return Amounts::nothing();
    }

    public function close(): void {}
}
