<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Contracts;

/** How much of what a source told could be tied to what another one says of the same: so many of so many, and those nobody can tie. */
final readonly class Agreement
{
    public function __construct(public int $tied, public int $of, public int $cannot = 0) {}
}
